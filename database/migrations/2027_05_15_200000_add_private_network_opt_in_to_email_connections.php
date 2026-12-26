<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_15_200000_add_private_network_opt_in_to_email_connections.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use App\Support\UrlSafety;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

/**
 * Netzschutz für den IMAP-Eingang (Phase 207, W1-B): Freigabe für Server im
 * eigenen Netz. Bestehende Postfächer, die heute einen internen Server abrufen,
 * behalten ihn (Freigabe gesetzt; wirkt nur, wenn der Betreiber sie zulässt).
 *
 * `tls` heißt jetzt STARTTLS, wie der Dialog es beschriftet; bisher verband die
 * Bibliothek damit sofort verschlüsselt. Auf Port 993 lief das, dort wird `ssl` daraus.
 */
return new class extends Migration {
    public function up(): void {
        Schema::table('email_connections', function (Blueprint $table): void {
            $table->boolean('is_private_network_allowed')->default(false);
        });

        DB::table('email_connections')
            ->where('encryption', 'tls')
            ->where('port', 993)
            ->update(['encryption' => 'ssl']);

        $internal = DB::table('email_connections')
            ->where(fn ($query) => $query->whereNull('transport')->orWhereIn('transport', ['', 'imap']))
            ->whereNotNull('host')
            ->get(['id', 'host'])
            ->filter(static fn (object $row): bool => trim((string) $row->host) !== '' && ! UrlSafety::isPubliclyRoutableHost((string) $row->host))
            ->pluck('id');
        if ($internal->isNotEmpty()) {
            DB::table('email_connections')->whereIn('id', $internal->all())->update(['is_private_network_allowed' => true]);
        }
    }

    public function down(): void {
        Schema::table('email_connections', function (Blueprint $table): void {
            $table->dropColumn('is_private_network_allowed');
        });
    }
};
