<?php

namespace Shirahcan\QaKit\Tests;

use Shirahcan\QaKit\Documents\DocumentCategories;
use Shirahcan\QaKit\Models\QaDocumentTemplate;

/** v0.61.0: a kind of test document sits in a group within its audience, filled by default, never over an admin's edit. */
class DocumentCategoriesTest extends RegisterTestCase
{
    public function test_defaults_carry_their_category_and_an_admin_edit_is_kept(): void
    {
        QaDocumentTemplate::ensureDefaults();
        $this->assertSame('identity', QaDocumentTemplate::query()->where('kind', 'passport')->value('category'));

        QaDocumentTemplate::query()->where('kind', 'passport')->update(['category' => 'travel_health']);
        QaDocumentTemplate::ensureDefaults();
        $this->assertSame('travel_health', QaDocumentTemplate::query()->where('kind', 'passport')->value('category'));
    }

    public function test_a_row_made_before_categories_gains_its_default(): void
    {
        QaDocumentTemplate::ensureDefaults();
        QaDocumentTemplate::query()->update(['category' => null]);
        QaDocumentTemplate::ensureDefaults();
        $this->assertSame('identity', QaDocumentTemplate::query()->where('kind', 'passport')->value('category'));
    }

    public function test_every_default_names_a_known_category(): void
    {
        foreach (DocumentCategories::DEFAULTS as $kind => $category) {
            $this->assertTrue(DocumentCategories::isKnown($category), "{$kind} names {$category}");
        }
        $this->assertSame('identity', DocumentCategories::list()[0]['key']);
    }
}
