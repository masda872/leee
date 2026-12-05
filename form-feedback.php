<?php

final class FormIssue extends DomainException {
    public function __construct(public readonly string $field, string $message, public readonly bool $preserveValue = true) {
        parent::__construct($message);
    }
}

final class FormFeedback {
    private bool $rendered = false;

    /** @param array<string,mixed> $values User-entered values for the failed form. */
    public function __construct(public readonly ?FormIssue $issue = null, private readonly array $values = []) {}

    public function matches(string $action, array $identity = []): bool {
        if (($this->values['action'] ?? null) !== $action) return false;
        foreach ($identity as $name => $expected) {
            if ($this->value($name, '') !== (string)$expected) return false;
        }
        return true;
    }

    public function value(string $name, mixed $fallback = ''): mixed {
        $value = $this->values[$name] ?? null;
        return is_string($value) ? $value : $fallback;
    }

    public function choices(string $name, array $fallback = []): array {
        if (!$this->values) return $fallback;
        return array_values(array_filter((array)($this->values[$name] ?? []), 'is_string'));
    }

    public function attributes(string $field, string $prefix = 'field'): string {
        if ($this->issue?->field !== $field) return '';
        return ' aria-invalid="true" aria-describedby="'.esc($prefix.'-'.$field.'-error').'"';
    }

    public function message(string $field, string $prefix = 'field'): string {
        if ($this->issue?->field !== $field || $this->rendered) return '';
        $this->rendered = true;
        return '<span class="field-error" id="'.esc($prefix.'-'.$field.'-error').'" role="alert">'.esc($this->issue->getMessage()).'</span>';
    }

    public function remaining(): string {
        if (!$this->issue || $this->rendered) return '';
        return '<p role="alert">'.esc($this->issue->getMessage()).'</p>';
    }
}
