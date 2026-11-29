<?php

namespace Shirahcan\QaKit\Extract;

/**
 * Reads one kind of testable thing from code (routes, pages, journey steps, emails...). A product registers its
 * extractors with the container tag {@see \Shirahcan\QaKit\QaKitServiceProvider::EXTRACTORS_TAG}.
 *
 * ⚠ An extractor that cannot read its source must THROW, never yield nothing: an empty yield retires every unit of
 * that source, which reads as "the feature was removed" when the truth is "we could not look".
 */
interface UnitExtractor
{
    /** A stable name for this extractor; units it stops yielding are retired within this source only. */
    public function source(): string;

    /** @return iterable<ExtractedUnit> */
    public function extract(): iterable;
}
