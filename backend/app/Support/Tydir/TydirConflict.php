<?php

namespace App\Support\Tydir;

use RuntimeException;

/** Something from TYDIR that this TYDAL can't take as it is: the message says what to do. */
class TydirConflict extends RuntimeException {}
