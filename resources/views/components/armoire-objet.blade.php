{{-- Un dossier posé sur une étagère, dessiné selon son support : classeur, dossier suspendu ou boîte d'archives. --}}
{{-- $accessible : sans accès, la place est montrée occupée, sans nom ni action. --}}
{{-- Proportions, ombres et rangement serré repris de la maquette de l'utilisateur (2026-12-03). --}}
@props(['dossier', 'accessible' => true, 'trouve' => false, 'choisi' => false])

@php
    // Proportions de la maquette : classeur trapu (31 × 96 px) qui occupe presque toute la hauteur de l'étagère,
    // boîte large d'environ quatre classeurs, porte-documents moins haut que les classeurs.
    $forme = [
        'classeur' => 'h-24 w-[31px] rounded-t-[5px] rounded-b-[2px]',
        'suspendu' => 'h-19 w-22 rounded-md ml-9 mr-1',
        'boite' => 'h-20 w-34 rounded-[3px] ml-0.5 mr-2.5',
    ][$dossier->support] ?? 'h-24 w-[31px] rounded-t-[5px] rounded-b-[2px]';

    $couleur = $accessible ? \App\Models\DossierClassement::classesCouleur($dossier->couleurAffichee()) : 'bg-zinc-400 text-zinc-100';
    // Le dossier suspendu se voit par sa fiche blanche ; sa couleur reste sur les chemises à côté.
    $teinte = $accessible && $dossier->support === 'suspendu' ? 'bg-[#fff] text-[#111] ring-1 ring-[#cfd4da]' : $couleur;
    $relief = 'pointer-events-none absolute inset-0 rounded-[inherit] bg-linear-to-r from-[#fff]/25 via-transparent to-[#000]/25';
    // Ombre portée : sur le dossier voisin et sur le fond de l'armoire.
    $ombre = 'shadow-[2px_0_2px_rgb(0_0_0/0.45),5px_3px_9px_rgb(0_0_0/0.22)]';
    // Ombre de contact sur la planche, sous le dossier.
    $ombreSol = 'pointer-events-none absolute -right-1 -bottom-[7px] -left-0.5 h-2 rounded-[50%] bg-[#000]/30 blur-[2px]';
    // N° de place sur l'étagère, en pastille pour les boîtes et les dossiers suspendus.
    $pastille = 'absolute top-1 left-1 z-10 flex size-4 items-center justify-center rounded-full bg-[#0c1f6e] text-[9px] leading-none font-bold text-[#fff]';
@endphp

@if ($accessible)
    <button {{ $attributes }} type="button" wire:click="choisir({{ $dossier->id }})" title="{{ $dossier->rang ? 'n° '.$dossier->rang.' · ' : '' }}{{ $dossier->nom }} · {{ $dossier->courriers_count }} {{ __('courrier(s)') }}"
        aria-label="{{ $dossier->nom }} ({{ $dossier->courriers_count }} {{ __('courrier(s)') }})"
        @class([
            'relative flex shrink-0 cursor-pointer flex-col items-center transition hover:-translate-y-1.5 focus-visible:-translate-y-1.5',
            $forme, $teinte, $ombre,
            '-translate-y-1.5 outline-3 outline-offset-2 outline-[#f5b21a]' => $trouve || $choisi,
        ])>
        <span class="{{ $ombreSol }}" aria-hidden="true"></span>
        @if ($dossier->support === 'boite')
            {{-- Volume : dessus et côté du carton, puis couvercle débordant, poignée découpée et étiquette. --}}
            <span class="{{ $relief }}"></span>
            <span class="absolute -top-2 left-0 h-2 w-full origin-bottom-left skew-x-[-45deg] {{ $couleur }} brightness-110"></span>
            <span class="absolute top-0 -right-2 h-full w-2 origin-top-left skew-y-[-45deg] {{ $couleur }} brightness-75"></span>
            <span class="absolute -inset-x-[3px] top-0 h-4 rounded-t-[3px] border-b border-[#000]/30 {{ $couleur }} brightness-105 shadow-[0_2px_3px_rgb(0_0_0/0.25)]"></span>
            @if ($dossier->rang)<span class="{{ $pastille }}">{{ $dossier->rang }}</span>@endif
            <span class="relative mt-[22px] h-2.5 w-10 shrink-0 rounded-[2px] bg-[#1f1a14] shadow-[inset_0_2px_3px_rgb(0_0_0/0.6)]"></span>
            <span class="relative mt-auto mb-2.5 line-clamp-2 w-[72%] rounded-[3px] bg-[#fff] px-1 py-0.5 text-center text-[11px] leading-tight font-bold break-words text-[#111] shadow-[0_1px_1px_rgb(0_0_0/0.25)] ring-1 ring-[#000]/25">{{ $dossier->nom }}</span>
        @elseif ($dossier->support === 'suspendu')
            {{-- Chemises de couleur serrées à côté, puis la fiche blanche qui porte le nom. --}}
            <span class="absolute bottom-0 -left-[34px] flex h-[126%] items-end gap-0.5 drop-shadow-[2px_0_2px_rgb(0_0_0/0.35)]" aria-hidden="true">
                <span class="h-[96%] w-2.5 rounded-t-[3px] {{ $couleur }} brightness-90"></span>
                <span class="h-full w-2.5 rounded-t-[3px] {{ $couleur }}"></span>
                <span class="h-[98%] w-2.5 rounded-t-[3px] {{ $couleur }} brightness-110"></span>
            </span>
            @if ($dossier->rang)<span class="{{ $pastille }}">{{ $dossier->rang }}</span>@endif
            <span class="relative flex h-full w-full flex-col items-center justify-center gap-1.5 px-1.5">
                <flux:icon.document-text variant="solid" class="size-5 shrink-0 text-[#0b4cf0]" />
                <span class="line-clamp-2 w-full rounded-[3px] bg-[#f3f4f6] px-1 py-0.5 text-center text-[11px] leading-tight font-semibold break-words">{{ $dossier->nom }}</span>
            </span>
        @else
            {{-- Dessus du classeur, pli de la tranche, étiquette blanche en haut (nom écrit de bas en haut, sur deux lignes
                 si besoin : « Classeur » / « 01 »), l'anneau pour le tirer, puis le n° de place en bas. --}}
            <span class="{{ $relief }}"></span>
            <span class="pointer-events-none absolute inset-y-0 left-[3px] w-px bg-[#000]/20"></span>
            <span class="absolute -top-1 left-0 h-1 w-full origin-bottom-left skew-x-[-45deg] rounded-t-[2px] {{ $couleur }} brightness-125"></span>
            <span class="relative mt-1.5 flex h-14 w-[23px] shrink-0 items-center justify-center overflow-hidden rounded-[3px] bg-[#fff] px-px py-1 shadow-[inset_0_0_0_1px_rgb(0_0_0/0.08),0_1px_1px_rgb(0_0_0/0.2)]">
                <span class="max-h-full rotate-180 overflow-hidden text-[9px] leading-[1.05] font-bold break-words text-[#111]" style="writing-mode: vertical-rl">{{ $dossier->nom }}</span>
            </span>
            <span class="relative mt-auto size-4 shrink-0 rounded-full border-[3px] border-[#e5e7eb] bg-[#111827] shadow-[0_1px_1px_rgb(0_0_0/0.4)]"></span>
            <span class="relative mt-0.5 mb-1 h-2 text-[8px] leading-none font-bold">{{ $dossier->rang }}</span>
        @endif
    </button>
@else
    <div {{ $attributes }} class="relative flex shrink-0 items-center justify-center {{ $forme }} {{ $teinte }} {{ $ombre }}" title="{{ __('Dossier non accessible') }}">
        <span class="{{ $ombreSol }}" aria-hidden="true"></span>
        <span class="{{ $relief }}"></span>
        @if ($dossier->rang)<span class="absolute top-1 text-[10px] leading-none font-bold">{{ $dossier->rang }}</span>@endif
        <flux:icon.lock-closed class="relative size-4" />
    </div>
@endif
