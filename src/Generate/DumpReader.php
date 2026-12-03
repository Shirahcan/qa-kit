<?php

namespace Shirahcan\QaKit\Generate;

/**
 * What the product knows about its own code, for the {@see AuditGate} (v0.17.0, Porter work sessions). The product
 * implements it over its code dumps and page crawls; the kit never reads a product's tables.
 */
interface DumpReader
{
    /**
     * A route by method and concrete or pattern URI (`api/v1/client/cases/{caseId}` or `/api/v1/client/cases/9f3e`).
     *
     * @return array{roles: list<string>, fields: list<string>}|null null when there is no such route
     */
    public function route(string $method, string $uri): ?array;

    /** Whether a page exists at this concrete or pattern path. */
    public function page(string $path): bool;

    /**
     * Every word the page shows that the product could read: its source's words, labels and buttons, and what a tab saw
     * there. Null when the page is unknown.
     *
     * @return list<string>|null
     */
    public function pageWords(string $path): ?array;

    /** Whether any page (source or crawl) shows these words. */
    public function wordsAnywhere(string $words): bool;

    /** @return array{subject: string}|null an email template by slug */
    public function template(string $slug): ?array;

    /** @return array{fields: list<string>}|null a record type by its class short name */
    public function model(string $name): ?array;

    /** Whether a test-data operation (`server make <operation>`) exists. */
    public function operation(string $key): bool;

    /** The audience of a person a walk names by email (client, consultant, ...), or null when unknown. */
    public function audienceOf(string $person): ?string;
}
