<?php

namespace Shirahcan\QaKit\Resources;

/**
 * Counts tokens for chunk sizing. The default is deliberately conservative (3 characters a token, rounded up, so code
 * and markup are over-counted rather than under): a chunk sized by it always fits. A product may bind a model's own
 * counter instead.
 */
class TokenCounter
{
    public function count(string $text): int
    {
        return (int) ceil(mb_strlen($text) / 3);
    }
}
