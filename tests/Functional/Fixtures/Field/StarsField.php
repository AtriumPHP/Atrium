<?php

declare(strict_types=1);

namespace Atrium\Tests\Functional\Fixtures\Field;

use Atrium\Form\Field\Field;

/**
 * A field type whose widget template lives OUTSIDE the @Atrium namespace,
 * proving third-party field types render with no core registration (PLG-07/09).
 */
final class StarsField extends Field
{
    public function getType(): string
    {
        return 'stars';
    }

    public function getWidgetTemplate(): string
    {
        return '@AtriumTest/widget/stars.html.twig';
    }
}
