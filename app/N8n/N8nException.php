<?php

namespace App\N8n;

use RuntimeException;

/**
 * n8n did not take the request: unreachable, workflow inactive, secret refused...
 * The message, in French, is shown as is in Filament.
 */
final class N8nException extends RuntimeException {}
