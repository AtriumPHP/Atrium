<?php

declare(strict_types=1);

namespace Atrium\Exception;

/**
 * Thrown by an action handler or a persistence hook to refuse an operation for a
 * reason the user can act on. The transaction rolls back and the message is
 * shown: next to `$field` on a form, otherwise as an error toast.
 *
 * Any other exception still propagates, so real faults stay loud.
 */
final class OperationRefused extends \RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?string $field = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, previous: $previous);
    }
}
