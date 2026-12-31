<?php
/*
 * Created on   : Thu Dec 31 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_26_300000_widen_file_hash_of_bank_statements.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Eine Datei mit mehreren Auszügen (QIF mit mehreren Konten) führt je Auszug den
 * Dateihash mit Anhang „-<Index>“. Die 64 Zeichen des SHA-256 reichten dafür
 * nicht; MariaDB wies den Import ab.
 */
return new class extends Migration {
    public function up(): void {
        Schema::table('bank_statements', function (Blueprint $table): void {
            $table->string('file_hash', 80)->change();
        });
    }

    public function down(): void {
        Schema::table('bank_statements', function (Blueprint $table): void {
            $table->string('file_hash', 64)->change();
        });
    }
};
