<?php
// includes/SubmitRejected.php
declare(strict_types=1);

namespace CocoFormLite;

if (!defined('ABSPATH')) { exit; }

/**
 * A submission stopped by one of the gates in Submit::process(). The message is
 * the visitor-facing text; `reason` is the machine-readable code the browser
 * script and the plain-POST fallback both key off (bad_nonce, honeypot, ...).
 */
final class SubmitRejected extends \RuntimeException
{
    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
