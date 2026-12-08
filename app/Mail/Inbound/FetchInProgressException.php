<?php

namespace App\Mail\Inbound;

use RuntimeException;

/**
 * Another fetch of the same mail account is still running (scheduler or a manual fetch).
 */
class FetchInProgressException extends RuntimeException {}
