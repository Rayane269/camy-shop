<?php

namespace App\Services;

use RuntimeException;

/** Erreur métier de caisse : le message est affiché tel quel au caissier. */
class CaisseException extends RuntimeException {}
