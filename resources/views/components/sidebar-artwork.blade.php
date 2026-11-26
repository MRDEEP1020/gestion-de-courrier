{{-- Habille la barre latérale avec les vrais visuels de la marque, au lieu d'un dessin à la main. --}}
<div class="pointer-events-none absolute inset-0 -z-10 overflow-hidden bg-cover bg-center"
    style="background-image: url('{{ asset('images/nsia/sidebar-background.jpeg') }}')">

    {{-- 1. Courbes bleues abstraites, surdimensionnées, derrière la nav. --}}
    <div class="absolute inset-0 mix-blend-screen bg-cover bg-top opacity-55"
        style="background-image: url('{{ asset('images/nsia/abstract-curves.jpeg') }}')"></div>

    {{-- Place les filets de lumière dorés derrière l'immeuble, pour ne pas délaver sa façade. --}}
    <div class="absolute inset-x-0 bottom-0 h-2/5 mix-blend-screen bg-cover bg-center opacity-45"
        style="background-image: url('{{ asset('images/nsia/gold-light-trails.jpeg') }}'); mask-image: linear-gradient(to bottom, transparent, #000 40%); -webkit-mask-image: linear-gradient(to bottom, transparent, #000 40%)"></div>

    {{-- 3. Vrai bâtiment NSIA, ancré en bas à droite, ratio natif. --}}
    <img src="{{ asset('images/nsia/building-real.jpg') }}" alt=""
        class="absolute right-0 bottom-0 h-auto w-[70%] mix-blend-lighten"
        style="mask-image: linear-gradient(to bottom, transparent, #000 40%), linear-gradient(to right, transparent, #000 40%); -webkit-mask-image: linear-gradient(to bottom, transparent, #000 40%), linear-gradient(to right, transparent, #000 40%); mask-composite: intersect; -webkit-mask-composite: source-in;">

    {{-- Assombrit légèrement le haut et le bas, pour garder lisibles le texte et la façade. --}}
    <div class="absolute inset-0 bg-linear-to-b from-black/35 via-transparent to-black/30"></div>

    {{-- Place le slogan de la marque dans le flux de la barre latérale, pour qu'il ne recouvre pas « Déconnexion ». --}}
</div>
