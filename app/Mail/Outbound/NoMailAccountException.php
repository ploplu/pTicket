<?php

namespace App\Mail\Outbound;

use RuntimeException;

/**
 * Neither the ticket's queue nor the ticket itself has a mail account to send from.
 */
class NoMailAccountException extends RuntimeException {}
