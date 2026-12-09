<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    // Demande du 2026-12-03 : chaque dossier a un numéro de place sur son étagère (1, 2, 3… de gauche à droite).
    // Les dossiers déjà rangés sont numérotés dans l'ordre naturel de leur nom (dates du calendrier, 2 avant 10).
    public function up(): void
    {
        Schema::table('dossiers_classement', function (Blueprint $table) {
            $table->unsignedSmallInteger('rang')->nullable()->after('colonne');
        });

        $cle = function (?string $nom): string {
            $texte = Str::lower(Str::ascii((string) $nom));
            $texte = preg_replace_callback('/(?<!\d)(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{4})(?!\d)/',
                fn ($m) => sprintf('%04d%02d%02d', $m[3], $m[2], $m[1]), $texte);

            return preg_replace_callback('/\d+/', fn ($m) => str_pad($m[0], 12, '0', STR_PAD_LEFT), $texte);
        };

        DB::table('dossiers_classement')->whereNotNull('armoire_id')->get(['id', 'nom', 'armoire_id', 'etagere', 'colonne'])
            ->groupBy(fn ($d) => "{$d->armoire_id}-{$d->etagere}-{$d->colonne}")
            ->each(function ($compartiment) use ($cle) {
                $compartiment->sortBy([fn ($a, $b) => [$cle($a->nom), $a->id] <=> [$cle($b->nom), $b->id]])
                    ->values()
                    ->each(fn ($d, $i) => DB::table('dossiers_classement')->where('id', $d->id)->update(['rang' => $i + 1]));
            });
    }

    public function down(): void
    {
        Schema::table('dossiers_classement', fn (Blueprint $table) => $table->dropColumn('rang'));
    }
};
