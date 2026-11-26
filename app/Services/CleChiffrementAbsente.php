<?php

namespace App\Services;

use RuntimeException;

// Refuse d'enregistrer un fichier en clair quand aucune clé de chiffrement n'est configurée.
class CleChiffrementAbsente extends RuntimeException {}
