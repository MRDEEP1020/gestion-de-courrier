{{-- Empile le statut et le chronomètre sur deux lignes plutôt que côte à côte. --}}
@props(['courrier', 'masquerTemps' => false])

<div class="space-y-1">
    <x-statut-badge :statut="$courrier->statut" />
    <div class="flex flex-wrap items-center gap-1">
        <x-chronometre :courrier="$courrier" :masquer-temps="$masquerTemps" />
    </div>
</div>
