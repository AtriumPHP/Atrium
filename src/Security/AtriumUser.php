<?php

declare(strict_types=1);

namespace Atrium\Security;

/**
 * Optional identity contract. A host's User MAY implement this to give the panel
 * shell a friendly display name and avatar. Implementing it is never required:
 * {@see CurrentUser} falls back to the Symfony user identifier when absent.
 *
 * Public API (PNL-05).
 */
interface AtriumUser
{
    /** Human-friendly name shown in the panel's user menu. */
    public function getDisplayName(): string;

    /** Absolute URL to an avatar image, or null to show initials/none. */
    public function getAvatarUrl(): ?string;
}
