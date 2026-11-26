<x-erreur
    code="413"
    :titre="__('Fichier trop volumineux')"
    :message="__('Le fichier envoyé dépasse la taille maximale acceptée. Il n\'a pas été enregistré.')"
    icone="document-arrow-up"
    ton="#B45309"
    :causes="[
        __('Le document numérisé est en très haute définition ou compte beaucoup de pages.'),
        __('Plusieurs fichiers ont été envoyés en une seule fois.'),
    ]"
    :conseils="[
        __('Numérisez en résolution standard (200 à 300 dpi) ou divisez le document en plusieurs fichiers.'),
        __('Envoyez les fichiers un par un, puis réessayez.'),
    ]"
/>
