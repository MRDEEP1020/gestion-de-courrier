<?php

namespace App\Services;

use RuntimeException;

// Signale un fichier chiffré illisible ou altéré, à distinguer d'une panne passagère du stockage.
class FichierChiffreInvalide extends RuntimeException {}
