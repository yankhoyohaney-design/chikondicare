<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Server-side input validation. Usage:
 *
 *   $v = Validator::make($_POST, [
 *       'first_name'    => 'required|max:60|name',
 *       'date_of_birth' => 'required|date|before_or_today',
 *       'phone'         => 'nullable|phone',
 *       'gender'        => 'required|in:male,female,other',
 *       'username'      => 'required|unique:staff,username',
 *   ]);
 *   if ($v->fails()) { ... $v->errors() ... }
 *   $clean = $v->validated();
 *
 * Rules: required, nullable, string, min:n, max:n, email, phone, name,
 * username, numeric, integer, min_value:n, max_value:n, in:a,b,c,
 * date, time, before_or_today, after_or_today, confirmed, password,
 * regex:/pattern/, exists:table,column, unique:table,column[,ignoreId]
 */
final class Validator
{
    private array $errors = [];
    private array $validated = [];

    private function __construct(private array $data, private array $rules, private array $labels)
    {
    }

    public static function make(array $data, array $rules, array $labels = []): self
    {
        $v = new self($data, $rules, $labels);
        $v->run();
        return $v;
    }

    public function fails(): bool
    {
        return $this->errors !== [];
    }

    public function errors(): array
    {
        return $this->errors;
    }

    /** Only the fields that had rules, trimmed. */
    public function validated(): array
    {
        return $this->validated;
    }

    private function run(): void
    {
        foreach ($this->rules as $field => $ruleString) {
            $rules = is_array($ruleString) ? $ruleString : explode('|', $ruleString);
            $raw   = $this->data[$field] ?? null;
            $value = is_string($raw) ? trim($raw) : $raw;

            $isEmpty = $value === null || $value === '' || $value === [];

            if (in_array('nullable', $rules, true) && $isEmpty) {
                $this->validated[$field] = null;
                continue;
            }

            foreach ($rules as $rule) {
                [$name, $param] = array_pad(explode(':', $rule, 2), 2, null);
                if ($name === 'nullable') {
                    continue;
                }
                if ($name !== 'required' && $isEmpty) {
                    continue;   // only 'required' reports empties
                }
                $message = $this->check($field, $name, $param, $value);
                if ($message !== null) {
                    $this->errors[$field][] = $message;
                    break;      // one error per field is enough
                }
            }

            if (!isset($this->errors[$field])) {
                $this->validated[$field] = $isEmpty ? null : $value;
            }
        }
    }

    private function label(string $field): string
    {
        return $this->labels[$field] ?? ucfirst(str_replace('_', ' ', $field));
    }

    private function check(string $field, string $rule, ?string $param, mixed $value): ?string
    {
        $label = $this->label($field);
        $str   = is_scalar($value) ? (string) $value : '';

        switch ($rule) {
            case 'required':
                return ($value === null || $value === '' || $value === []) ? "$label is required." : null;

            case 'string':
                return is_string($value) ? null : "$label must be text.";

            case 'min':
                return mb_strlen($str) < (int) $param ? "$label must be at least $param characters." : null;

            case 'max':
                return mb_strlen($str) > (int) $param ? "$label must not exceed $param characters." : null;

            case 'email':
                return filter_var($str, FILTER_VALIDATE_EMAIL) ? null : "$label must be a valid email address.";

            case 'phone':
                // Malawi formats: 0888123456, 0999123456, +265888123456, 01 234 567 (landline)
                $digits = preg_replace('/[\s\-]/', '', $str);
                return preg_match('/^(\+265|0)\d{8,9}$/', $digits) ? null : "$label must be a valid phone number (e.g. 0888123456 or +265888123456).";

            case 'name':
                return preg_match("/^[\p{L}][\p{L}\s'\-.]*$/u", $str) ? null : "$label may only contain letters, spaces, apostrophes and hyphens.";

            case 'username':
                return preg_match('/^[a-zA-Z0-9._]{3,50}$/', $str) ? null : "$label may only contain letters, numbers, dots and underscores (3-50 characters).";

            case 'numeric':
                return is_numeric($str) ? null : "$label must be a number.";

            case 'integer':
                return filter_var($str, FILTER_VALIDATE_INT) !== false ? null : "$label must be a whole number.";

            case 'min_value':
                return is_numeric($str) && (float) $str >= (float) $param ? null : "$label must be at least $param.";

            case 'max_value':
                return is_numeric($str) && (float) $str <= (float) $param ? null : "$label must not be more than $param.";

            case 'in':
                return in_array($str, explode(',', (string) $param), true) ? null : "$label has an invalid value.";

            case 'date':
                $d = \DateTime::createFromFormat('Y-m-d', $str);
                return ($d && $d->format('Y-m-d') === $str) ? null : "$label must be a valid date.";

            case 'time':
                return preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $str) ? null : "$label must be a valid time (HH:MM).";

            case 'before_or_today':
                return $str <= date('Y-m-d') ? null : "$label cannot be in the future.";

            case 'after_or_today':
                return $str >= date('Y-m-d') ? null : "$label cannot be in the past.";

            case 'confirmed':
                return ($this->data[$field . '_confirmation'] ?? null) === $value ? null : "$label confirmation does not match.";

            case 'password':
                $min = (int) Config::get('security.password_min_length', 8);
                $ok  = mb_strlen($str) >= $min
                    && preg_match('/[A-Z]/', $str)
                    && preg_match('/[a-z]/', $str)
                    && preg_match('/\d/', $str);
                return $ok ? null : "$label must be at least $min characters and include upper-case, lower-case and a number.";

            case 'regex':
                return preg_match((string) $param, $str) ? null : "$label format is invalid.";

            case 'exists':
                [$table, $column] = $this->tableColumn($param);
                $count = Database::getInstance()->fetchValue("SELECT COUNT(*) FROM `$table` WHERE `$column` = ?", [$str]);
                return (int) $count > 0 ? null : "The selected $label does not exist.";

            case 'unique':
                $parts = explode(',', (string) $param);
                [$table, $column] = $this->tableColumn($parts[0] . ',' . ($parts[1] ?? ''));
                $sql    = "SELECT COUNT(*) FROM `$table` WHERE `$column` = ?";
                $params = [$str];
                if (isset($parts[2]) && $parts[2] !== '') {
                    $sql .= ' AND id <> ?';
                    $params[] = (int) $parts[2];
                }
                $count = Database::getInstance()->fetchValue($sql, $params);
                return (int) $count === 0 ? null : "$label is already in use.";
        }

        throw new \InvalidArgumentException("Unknown validation rule: $rule");
    }

    /** Table/column names come from code, but are still whitelisted to identifier chars. */
    private function tableColumn(?string $param): array
    {
        [$table, $column] = array_pad(explode(',', (string) $param), 2, '');
        foreach ([$table, $column] as $ident) {
            if (!preg_match('/^[a-z_][a-z0-9_]*$/i', $ident)) {
                throw new \InvalidArgumentException("Invalid identifier in validation rule: $ident");
            }
        }
        return [$table, $column];
    }
}
