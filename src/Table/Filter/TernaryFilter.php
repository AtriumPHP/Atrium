<?php

declare(strict_types=1);

namespace Atrium\Table\Filter;

use Atrium\DataProvider\Condition;

/**
 * A three-state filter over a boolean field: all (no filter), true or false.
 * With {@see nullable()} it asks instead whether the field has a value.
 * Rendered as a select; values are `''` (all), `'1'` (true) and `'0'` (false).
 */
final class TernaryFilter extends Filter
{
    private bool $nullable = false;

    private string $placeholder = 'All';

    private string $trueLabel = 'Yes';

    private string $falseLabel = 'No';

    public static function make(string $name): self
    {
        return new self($name);
    }

    public function placeholder(string $placeholder): self
    {
        $this->placeholder = $placeholder;

        return $this;
    }

    public function labels(string $true, string $false): self
    {
        $this->trueLabel = $true;
        $this->falseLabel = $false;

        return $this;
    }

    /**
     * Filter on whether the field has a value rather than on a boolean: "true"
     * matches IS NOT NULL and "false" IS NULL. For timestamps used as flags,
     * such as `publishedAt` or `verifiedAt`.
     */
    public function nullable(bool $nullable = true): self
    {
        $this->nullable = $nullable;

        return $this;
    }

    public function conditions(string $value): array
    {
        return match ($value) {
            '1' => [$this->getField() => $this->nullable ? Condition::NotNull : true],
            '0' => [$this->getField() => $this->nullable ? null : false],
            default => [],
        };
    }

    public function toView(string $value): array
    {
        return [
            'template' => $this->getTemplate(),
            'name' => $this->name,
            'label' => $this->getLabel(),
            'value' => \in_array($value, ['0', '1'], true) ? $value : '',
            'options' => [
                ['value' => '', 'label' => $this->placeholder],
                ['value' => '1', 'label' => $this->trueLabel],
                ['value' => '0', 'label' => $this->falseLabel],
            ],
        ];
    }
}
