<?php

namespace App\Support\Competitors;

use RuntimeException;

/**
 * A price check that could not be done. The message is safe to show to a brand.
 */
class PriceSourceException extends RuntimeException
{
    /**
     * @param  bool  $stopAll  true when every other check would fail too, e.g. no credits left
     * @param  int  $credits  credits the failed check still used
     */
    public function __construct(string $message, public readonly bool $stopAll = false, public readonly int $credits = 0)
    {
        parent::__construct($message);
    }
}
