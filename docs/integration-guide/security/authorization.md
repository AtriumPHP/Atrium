# Authorization

> Gate who can access a resource, list its records, create, edit, view or delete
> them — wired to your app's security voters with no Atrium-specific abstractions.

## When to use

Override the authorization hooks on `AdminResource` whenever the panel should not
be fully open — to integrate Symfony Security voters (`isGranted`), per-tenant
rules, ownership checks, or a read-only mode.

The default is **open** (every hook returns `true`): Atrium ships no opinion
about your security model, so you opt in by overriding only the hooks you need.
When you do, the rule is enforced automatically at three levels:

- **Panel access** — `canAccess()` gates the resource entirely: a denied resource
  disappears from the sidebar and every one of its pages returns **403**.
- **Page boundary** — the controller returns **403** for a denied list, create or
  edit page (`canViewAny`, `canCreate`, `canEdit`).
- **Form save** — `canCreate()` / `canEdit()` are re-checked server-side on form
  submit, so a crafted Live-action POST cannot bypass the page guard.
- **Table actions** — the built-in Edit / Delete / "New" actions are **hidden**
  when not permitted and **refuse to run** if triggered anyway; a bulk delete acts
  only on the records the user may delete.

## Example

Resources are autowired Symfony services, so you can inject
`Symfony\Bundle\SecurityBundle\Security` directly:

```php
namespace App\Admin;

use Atrium\Resource\AdminResource;
use App\Entity\Article;
use Symfony\Bundle\SecurityBundle\Security;

final class ArticleResource extends AdminResource
{
    public function __construct(private readonly Security $security)
    {
    }

    public function getEntityClass(): string
    {
        return Article::class;
    }

    // Only editors may reach the list at all.
    public function canViewAny(): bool
    {
        return $this->security->isGranted('ROLE_EDITOR');
    }

    // Same role gates the create page and the "New" button.
    public function canCreate(): bool
    {
        return $this->security->isGranted('ROLE_EDITOR');
    }

    // Voter-backed per-record edit gate.
    public function canEdit(object $record): bool
    {
        return $record instanceof Article
            && $this->security->isGranted('ARTICLE_EDIT', $record);
    }

    // Only admins may delete.
    public function canDelete(object $record): bool
    {
        return $this->security->isGranted('ROLE_ADMIN');
    }
}
```

You do not need to override every hook — the base class returns `true` for any
hook you leave alone. Override only what you restrict.

### Hiding a resource from the sidebar without blocking access

```php
// The resource is reachable by direct link but absent from the navigation.
public function shouldRegisterNavigation(): bool
{
    return false;
}
```

### Blocking a resource entirely for a user

```php
// Hides the nav entry *and* 403s every page for the resource.
public function canAccess(): bool
{
    return $this->security->isGranted('ROLE_EDITOR');
}
```

`canAccess()` defaults to `canViewAny()`, so "can see the list" and "can reach
the resource" coincide unless you separate them explicitly (e.g. a resource
reached only through record links, never via the sidebar).

### Authorizing custom actions

The built-in table actions declare their ability automatically (`EditAction` →
`edit`, `DeleteAction` → `delete`, `CreateAction` → `create`). Wire a **custom**
action into the same gates with `Action::authorize()`:

```php
use Atrium\Action\Action;

Action::make('publish')
    ->authorize('edit') // hidden + refused unless canEdit($record) is true
    ->action(fn (object $record, $writer) => /* publish logic … */);
```

An action with no ability is always visible — gate it yourself with `visible()` if
you need conditional rendering without a named hook.

## API reference

### Per-record and per-operation hooks

| Method | Signature | Description |
| --- | --- | --- |
| `canViewAny` | `canViewAny(): bool` | May the user open the resource's list page? Gates the list page, navigation entry, and `canAccess()` by default. |
| `canCreate` | `canCreate(): bool` | May the user create a record? Gates the create page, the form save, and the built-in "New" header action. |
| `canEdit` | `canEdit(object $record): bool` | May the user edit this record? Gates the edit page, the form save, and the built-in Edit action. |
| `canDelete` | `canDelete(object $record): bool` | May the user delete this record? Gates the built-in Delete action (record and bulk). |
| `canView` | `canView(object $record): bool` | May the user view this record? Gates the read-only View screen and `ViewAction`. |
| `can` | `can(string $ability, ?object $record = null): bool` | Dispatch a named ability (`viewAny`, `create`, `edit`, `delete`, `view`) to the hook above. Record-scoped abilities deny without a record; an unknown ability is allowed. |

All default to `true`. Override only the ones you restrict.

### Resource-level access and navigation

| Method | Signature | Description |
| --- | --- | --- |
| `canAccess` | `canAccess(): bool` | Resource-level gate: hides the navigation entry **and** 403s every page. Defaults to `canViewAny()`. Override to separate "can reach the resource" from "can list its records". |
| `shouldRegisterNavigation` | `shouldRegisterNavigation(): bool` | Whether to list this resource in the sidebar. Return `false` to keep it accessible (pages work) but hidden from the menu — e.g. a detail resource reached only through record links. |

## See also

- [Authentication](authentication.md) — protecting the panel with a Symfony
  firewall
- [Navigation](../resources/navigation.md) — `getNavigationSort()`,
  `getNavigationBadge()`, groups and icons
- [Record lifecycle hooks](../resources/lifecycle-hooks.md) — data and
  side-effect hooks around save and delete
- [Actions](../actions/overview.md) — `Action::authorize()` for custom actions
