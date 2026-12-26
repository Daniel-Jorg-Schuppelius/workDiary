<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMigrationCleanupTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Migration;

use App\Enums\MailClient\{MailMigrationItemState, MailMigrationStatus};
use App\Models\MailClient\{MailMigrationItem, MailMigrationRun};
use App\Models\Platform\User;
use App\Services\MailClient\Migration\{MailMigrationFiles, MailMigrationOffboardingStep};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\{Artisan, Storage};
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Umstiegsläufe sind Mailinhalt auf Zeit (MVP-2091): abgeschlossene und
 * liegengebliebene Läufe samt Rohdateien laufen ab, verwaiste Dateien auch,
 * und beim Austritt entfallen die Läufe der Person.
 */
final class MailMigrationCleanupTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-12-18 10:00:00');
        $this->setUpOrganization();
        Storage::fake(MailMigrationFiles::DISK);
    }

    private function migrationRun(User $owner, MailMigrationStatus $status, int $daysAgo): MailMigrationRun {
        $run = MailMigrationRun::factory()->ownedBy($owner)->create(['status' => $status, 'finished_at' => $status === MailMigrationStatus::Completed ? now()->subDays($daysAgo) : null]);
        MailMigrationRun::query()->withoutGlobalScopes()->whereKey($run->id)->update(['updated_at' => now()->subDays($daysAgo)]);
        MailMigrationItem::factory()->create([
            'mail_migration_run_id' => $run->id,
            'position' => 1,
            'state' => MailMigrationItemState::Pending,
            'file_path' => app(MailMigrationFiles::class)->put((int) $run->organization_id, 'Rohdatei'),
        ]);

        return $run;
    }

    private static function exists(MailMigrationRun $run): bool {
        return MailMigrationRun::query()->withoutGlobalScopes()->whereKey($run->id)->exists();
    }

    public function test_expired_runs_and_orphaned_files_are_removed(): void {
        $anna = $this->orgUser();
        $recent = $this->migrationRun($anna, MailMigrationStatus::Completed, 3);
        $finished = $this->migrationRun($anna, MailMigrationStatus::Completed, 31);
        $paused = $this->migrationRun($anna, MailMigrationStatus::Paused, 15);
        $hanging = $this->migrationRun($anna, MailMigrationStatus::Running, 15);
        $files = app(MailMigrationFiles::class);
        $disk = Storage::disk(MailMigrationFiles::DISK);
        $orphan = $files->put((int) $this->organization->id, 'ohne Eintrag');
        $fresh = $files->put((int) $this->organization->id, 'gerade hochgeladen');
        // Das Alter einer Datei misst die Platte, nicht die Testuhr.
        touch($disk->path($orphan), now()->subDays(2)->getTimestamp());
        touch($disk->path($fresh), now()->subHour()->getTimestamp());

        $this->assertSame(0, Artisan::call('mailclient:prune-migrations'));

        $this->assertTrue(self::exists($recent));
        $this->assertFalse(self::exists($finished));
        $this->assertFalse(self::exists($paused));
        $this->assertFalse(self::exists($hanging));
        $this->assertFalse($disk->exists($orphan));
        $this->assertTrue($disk->exists($fresh));
        $this->assertCount(2, $disk->allFiles(MailMigrationFiles::ROOT));
    }

    public function test_offboarding_discards_the_runs_of_the_person(): void {
        $anna = $this->orgUser();
        $ben = $this->orgUser();
        $annas = $this->migrationRun($anna, MailMigrationStatus::Paused, 1);
        $bens = $this->migrationRun($ben, MailMigrationStatus::Paused, 1);

        app(MailMigrationOffboardingStep::class)->onExit($anna);

        $this->assertFalse(self::exists($annas));
        $this->assertTrue(self::exists($bens));
        $this->assertCount(1, Storage::disk(MailMigrationFiles::DISK)->allFiles(MailMigrationFiles::ROOT));
    }
}
