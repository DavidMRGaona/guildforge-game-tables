<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Integration\PersonalData;

use App\Application\Media\Services\MediaFileReleaserInterface;
use App\Application\Messaging\Services\PrivateMessagesInterface;
use App\Application\PersonalData\Services\PersonalDataReaderInterface;
use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\GameTables\Infrastructure\Mail\GameTablesMailSubjects;
use Modules\GameTables\Infrastructure\Messaging\JoinRequestConversationContext;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignJoinRequestModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;
use Modules\GameTables\Tests\Support\BuildsTablesAndCampaigns;
use Tests\Support\Modules\ModuleTestCase;

/**
 * What hangs from the proposals an erased account leaves unpublished goes with them (their images,
 * the notices about them and the conversations about their requests), and none of it for a preview.
 */
final class ErasedProposalsTest extends ModuleTestCase
{
    use BuildsTablesAndCampaigns;

    protected ?string $moduleName = 'game-tables';

    protected bool $autoEnableModule = true;

    /** @var list<string> */
    public array $released = [];

    private UserModel $author;

    private GameTableModel $table;

    private CampaignModel $campaign;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('modules.settings.game-tables', []);
        $this->app->instance(MediaFileReleaserInterface::class, new readonly class($this) implements MediaFileReleaserInterface
        {
            public function __construct(private ErasedProposalsTest $test) {}

            public function release(string $storedPath): void
            {
                // As the real one, which waits for the commit by itself
                DB::afterCommit(function () use ($storedPath): void {
                    $this->test->released[] = $storedPath;
                });
            }
        });

        $this->author = UserModel::factory()->create(['display_name' => 'Autora']);
        $proposal = ['created_by' => $this->author->id, 'is_published' => false, 'frontend_creation_status' => 'draft'];
        $this->table = $this->makeTable([...$proposal, 'image_public_id' => 'game-tables/tables/2026/12/mesa.jpg']);
        $this->campaign = $this->makeCampaign([...$proposal, 'image_public_id' => 'game-tables/campaigns/2026/12/campana.jpg']);

        $this->conversationAboutARequest();
        // Only the notices under test: the message above may have left its own
        DB::table('site_notifications')->delete();
        $this->noticeAbout(GameTablesMailSubjects::TABLE, $this->table->id);
        $this->noticeAbout(GameTablesMailSubjects::CAMPAIGN, $this->campaign->id);
    }

    public function test_erasing_the_account_takes_the_images_notices_and_conversations_of_its_proposals(): void
    {
        $this->assertTrue($this->reader()->eraseFor($this->subject())->isRead());

        $this->assertModelMissing($this->table);
        $this->assertModelMissing($this->campaign);
        $this->assertEqualsCanonicalizing(['game-tables/tables/2026/12/mesa.jpg', 'game-tables/campaigns/2026/12/campana.jpg'], $this->released);
        $this->assertSame(0, DB::table('site_notifications')->count());
        $this->assertSame(0, DB::table('messaging_conversations')->count());
        $this->assertSame(0, CampaignJoinRequestModel::query()->count());
    }

    public function test_previewing_the_erasure_takes_nothing(): void
    {
        $this->assertTrue($this->reader()->previewErasure($this->subject())->isRead());

        $this->assertModelExists($this->table);
        $this->assertModelExists($this->campaign);
        $this->assertSame([], $this->released);
        $this->assertSame(2, DB::table('site_notifications')->count());
        $this->assertSame(1, DB::table('messaging_conversations')->count());
    }

    private function reader(): PersonalDataReaderInterface
    {
        return $this->app->make(PersonalDataReaderInterface::class);
    }

    private function subject(): PersonalDataSubject
    {
        return PersonalDataSubject::forAccount((string) $this->author->id);
    }

    private function noticeAbout(string $type, string $id): void
    {
        DB::table('site_notifications')->insert([
            'id' => (string) Str::uuid(),
            // Whoever reviews proposals, not the author: the core forgets the author's own notices anyway
            'user_id' => UserModel::factory()->create()->id,
            'category' => 'game-tables.moderation',
            'title' => 'Una propuesta para revisar',
            'url' => '/admin',
            'count' => 1,
            'subject_type' => $type,
            'subject_id' => $id,
            'notified_at' => now(),
            'sort_key' => random_int(1, 1_000_000),
        ]);
    }

    private function conversationAboutARequest(): void
    {
        // It was open once: somebody asked to join and wrote to its direction
        $director = UserModel::factory()->create(['display_name' => 'Dirección']);
        $record = $this->makeDirector(['user_id' => $director->id]);
        $this->directCampaign($record, $this->campaign);
        $player = UserModel::factory()->create(['display_name' => 'Jugadora']);
        $request = CampaignJoinRequestModel::query()->create([
            'id' => (string) Str::uuid(),
            'campaign_id' => $this->campaign->id,
            'user_id' => $player->id,
            'status' => 'pending',
            'message' => 'Quiero jugar',
        ]);
        $this->app->make(PrivateMessagesInterface::class)->postInContext($player, JoinRequestConversationContext::TYPE, $request->id, 'Hola');
        // Somebody else with an account on it would keep the draft
        $this->campaign->gameMasters()->detach($record->id);
    }
}
