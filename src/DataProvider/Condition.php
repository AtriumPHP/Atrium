<?php

declare(strict_types=1);

namespace Atrium\DataProvider;

/**
 * Filter values with a meaning beyond "equals this value".
 *
 * Used in place of a scalar in a `field => value` condition map, wherever one is
 * accepted: {@see DataQuery::$filters}, a filter's conditions or a resource's
 * scope. `null` keeps meaning IS NULL.
 */
enum Condition
{
    /** The field has any value (IS NOT NULL). */
    case NotNull;
}
