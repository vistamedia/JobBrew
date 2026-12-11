<?php

namespace App\Tracking;

use RuntimeException;

/**
 * A change JobBrew refuses: a letter with a forbidden term cannot be chosen,
 * copied or validated before it is corrected (decision 0068).
 */
final class ApplicationRefused extends RuntimeException {}
