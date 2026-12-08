<?php

namespace App\Auth\Directory;

use RuntimeException;

/** The directory could not be reached or answered with an error (not: wrong password). */
class DirectoryException extends RuntimeException {}
