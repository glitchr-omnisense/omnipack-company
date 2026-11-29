<?php

namespace Base\Company\Tests\Controller;

use Base\Admin\Test\CrudFieldsTestCase;

/**
 * The fields marked required on the deadlines' screen, against what a
 * deadline needs (see CrudFieldsTestCase): the title and the date, not the
 * SIREN, the date handled nor the notes - each able to take an empty value.
 */
final class CrudRequiredFieldsTest extends CrudFieldsTestCase
{
    protected static function sourceDirectory(): string
    {
        return __DIR__.'/../../src';
    }
}
