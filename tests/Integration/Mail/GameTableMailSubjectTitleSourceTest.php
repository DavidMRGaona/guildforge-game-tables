<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Integration\Mail;

use App\Application\Mail\Contracts\MailSubjectTitleSourceInterface;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Modules\GameTables\Infrastructure\Mail\GameTableMailSubjectTitleSource;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;
use Modules\GameTables\Tests\Support\BuildsTablesAndCampaigns;
use Tests\Support\Authorization\CreatesUsersWithPermissions;
use Tests\Support\Mail\MailSubjectTitleSourceTestCase;

/**
 * What the tables somebody muted are called now (core#1229): the contract's checks, and who reads the
 * title of one that is not published.
 */
final class GameTableMailSubjectTitleSourceTest extends MailSubjectTitleSourceTestCase
{
    use BuildsTablesAndCampaigns;
    use CreatesUsersWithPermissions;

    protected ?string $moduleName = 'game-tables';

    protected function mailSubjectTitleSource(): MailSubjectTitleSourceInterface
    {
        return $this->app->make(GameTableMailSubjectTitleSource::class);
    }

    protected function createTitledSubject(UserModel $account): string
    {
        return $this->makeTable()->id;
    }

    protected function createTitledSubjectHiddenFrom(UserModel $account): string
    {
        return $this->makeTable(['is_published' => false])->id;
    }

    protected function changeSubjectTitle(string $id): string
    {
        GameTableModel::query()->findOrFail($id)->update(['title' => 'Los ecos del norte']);

        return 'Los ecos del norte';
    }

    /** Cancelled ones too: their page still opens */
    public function test_anybody_reads_the_title_of_one_whose_page_opens(): void
    {
        $cancelled = $this->makeTable(['title' => 'Los ecos', 'status' => 'cancelled']);

        $this->get(route('gametables.show', $cancelled->slug))->assertOk();
        $this->assertSame('Los ecos', $this->mailSubjectTitleFor(UserModel::factory()->create(), $cancelled->id));
    }

    public function test_one_that_is_not_published_is_named_to_whoever_created_or_directs_it(): void
    {
        $creator = UserModel::factory()->create();
        $director = UserModel::factory()->create();
        $hidden = $this->makeTable(['title' => 'La cripta', 'is_published' => false, 'created_by' => $creator->id]);
        $this->directTable($this->makeDirector(['user_id' => $director->id]), $hidden);
        $this->directTable($this->makeDirector(['user_id' => ($other = UserModel::factory()->create())->id]), $this->makeTable(['is_published' => false]));

        $this->get(route('gametables.show', $hidden->slug))->assertNotFound();
        $this->assertSame('La cripta', $this->mailSubjectTitleFor($creator, $hidden->id));
        $this->assertSame('La cripta', $this->mailSubjectTitleFor($director, $hidden->id));
        $this->assertNull($this->mailSubjectTitleFor($other, $hidden->id));
    }

    public function test_the_staff_who_see_the_list_or_review_read_any(): void
    {
        $hidden = $this->makeTable(['title' => 'La cripta', 'is_published' => false]);

        foreach (['view_any', 'update'] as $action) {
            $this->assertSame('La cripta', $this->mailSubjectTitleFor($this->editorWithPermissions(['gametables:gametables.'.$action]), $hidden->id));
        }

        $this->assertNull($this->mailSubjectTitleFor($this->editorWithPermissions(['gametables:gametables.create']), $hidden->id));
    }

    /** A session is directed by its campaign's directors, but for those left out of it */
    public function test_the_directors_of_a_campaign_read_the_title_of_its_sessions(): void
    {
        $director = UserModel::factory()->create();
        $campaign = $this->makeCampaign(['is_published' => false]);
        $this->directCampaign($this->makeDirector(['user_id' => $director->id]), $campaign);
        $leftOut = $this->makeDirector(['user_id' => UserModel::factory()->create()->id]);
        $this->directCampaign($leftOut, $campaign);
        $session = $this->makeTable(['campaign_id' => $campaign->id, 'title' => 'Sesión secreta', 'is_published' => false]);

        $session->gameMasters()->attach($leftOut->id, ['source' => 'inherited', 'excluded' => true, 'sort_order' => 0]);

        $this->assertSame('Sesión secreta', $this->mailSubjectTitleFor($director, $session->id));
        $this->assertNull($this->mailSubjectTitleFor(UserModel::query()->findOrFail($leftOut->user_id), $session->id));
        $this->assertNull($this->mailSubjectTitleFor(UserModel::factory()->create(), $session->id));
    }
}
