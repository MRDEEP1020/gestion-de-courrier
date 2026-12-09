{{-- Pastille d'une couleur de classeur. Les classes sont écrites en entier pour que Tailwind les garde. --}}
@props(['couleur'])

<span {{ $attributes->class(['block size-7 rounded-full ring-1 ring-black/20', \App\Models\DossierClassement::classesCouleur($couleur)]) }}></span>
