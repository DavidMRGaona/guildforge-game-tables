<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Integration\Mail;

use App\Application\Mail\Contracts\MailSubjectTitleSourceInterface;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Modules\GameTables\Infrastructure\Mail\CampaignMailSubjectTitleSource;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignModel;
use Modules\GameTables\Tests\Support\BuildsTablesAndCampaigns;
use Tests\Support\Authorization\CreatesUsersWithPermissions;
use Tests\Support\Mail\MailSubjectTitleSourceTestCase;

/**
 * What the campaigns somebody muted are called now (core#1229): the contract's checks, and who reads the
 * title of one that is not published.
 */
final class CampaignMailSubjectTitleSourceTest extends MailSubjectTitleSourceTestCase
{
    use BuildsTablesAndCampaigns;
    use CreatesUsersWithPermissions;

    protected ?string $moduleName = 'game-tables';

    protected function mailSubjectTitleSource(): MailSubjectTitleSourceInterface
    {
        return $this->app->make(CampaignMailSubjectTitleSource::class);
    }

    protected function createTitledSubject(UserModel $account): string
    {
        return $this->makeCampaign()->id;
    }

    protected function createTitledSubjectHiddenFrom(UserModel $account): string
    {
        return $this->makeCampaign(['is_published' => false])->id;
    }

    protected function changeSubjectTitle(string $id): string
    {
        CampaignModel::query()->findOrFail($id)->update(['title' => 'Los ecos del norte']);

        return 'Los ecos del norte';
    }

    /** Cancelled ones too: their page still opens */
    public function test_anybody_reads_the_title_of_one_whose_page_opens(): void
    {
        $cancelled = $this->makeCampaign(['title' => 'Los ecos', 'status' => 'cancelled']);

        $this->get(route('campaigns.show', $cancelled->slug))->assertOk();
        $this->assertSame('Los ecos', $this->mailSubjectTitleFor(UserModel::factory()->create(), $cancelled->id));
    }

    public function test_one_that_is_not_published_is_named_to_whoever_created_or_directs_it(): void
    {
        $creator = UserModel::factory()->create();
        $director = UserModel::factory()->create();
        $hidden = $this->makeCampaign(['title' => 'La cripta', 'is_published' => false, 'created_by' => $creator->id]);
        $this->directCampaign($this->makeDirector(['user_id' => $director->id]), $hidden);
        $this->directCampaign($this->makeDirector(['user_id' => ($other = UserModel::factory()->create())->id]), $this->makeCampaign(['is_published' => false]));

        $this->get(route('campaigns.show', $hidden->slug))->assertNotFound();
        $this->assertSame('La cripta', $this->mailSubjectTitleFor($creator, $hidden->id));
        $this->assertSame('La cripta', $this->mailSubjectTitleFor($director, $hidden->id));
        $this->assertNull($this->mailSubjectTitleFor($other, $hidden->id));
    }

    public function test_the_staff_who_see_the_list_or_review_read_any(): void
    {
        $hidden = $this->makeCampaign(['title' => 'La cripta', 'is_published' => false]);

        foreach (['view_any', 'update'] as $action) {
            $this->assertSame('La cripta', $this->mailSubjectTitleFor($this->editorWithPermissions(['gametables:campaigns.'.$action]), $hidden->id));
        }

        $this->assertNull($this->mailSubjectTitleFor($this->editorWithPermissions(['gametables:campaigns.create']), $hidden->id));
    }
}
