<?php

namespace App\Mcp;

use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use stdClass;

/** A group of MCP tools. Each tool is a method with the same name in camel case, and gets checked arguments. */
abstract class ToolSet
{
    protected const READ_ONLY = [];

    protected const DESTRUCTIVE = [];

    /**
     * name => [description, fields]. A field is [JSON schema, Laravel rules, rules of the items], see the helpers below.
     *
     * @return array<string, array{string, array<string, array>}>
     */
    abstract protected function definitions(): array;

    public function has(string $name): bool
    {
        return isset($this->definitions()[$name]);
    }

    public function isReadOnly(string $name): bool
    {
        return in_array($name, static::READ_ONLY, true);
    }

    /** The list for "tools/list" */
    public function describe(): array
    {
        $tools = [];
        foreach ($this->definitions() as $name => [$description, $fields]) {
            $properties = $required = [];
            foreach ($fields as $field => [$schema, $rules]) {
                $properties[$field] = $schema;
                if (str_starts_with($rules, 'required|')) {
                    $required[] = $field;
                }
            }
            $tools[] = [
                'name'        => $name,
                'description' => $description,
                'inputSchema' => array_filter(['type' => 'object', 'properties' => $properties ?: new stdClass, 'required' => $required]),
                'annotations' => ['readOnlyHint' => $this->isReadOnly($name), 'destructiveHint' => in_array($name, static::DESTRUCTIVE, true)],
            ];
        }

        return $tools;
    }

    public function call(string $name, array $arguments): array
    {
        $rules = [];
        foreach ($this->definitions()[$name][1] as $field => $definition) {
            $rules[$field] = $definition[1];
            foreach ($definition[2] ?? [] as $item => $itemRules) {
                $rules["{$field}.{$item}"] = $itemRules;
            }
        }

        return $this->{Str::camel($name)}(Validator::make($arguments, $rules)->validate());
    }

    protected function string(string $text, string $rules = 'sometimes|nullable|string|max:255'): array
    {
        return [['type' => 'string', 'description' => $text], $rules];
    }

    protected function integer(string $text, string $rules = 'sometimes|integer|min:1'): array
    {
        return [['type' => 'integer', 'minimum' => 1, 'description' => $text], $rules];
    }

    protected function boolean(string $text): array
    {
        return [['type' => 'boolean', 'description' => $text], 'sometimes|boolean'];
    }

    protected function enum(string $text, array $values): array
    {
        return [['type' => 'string', 'enum' => $values, 'description' => $text], 'sometimes|in:' . implode(',', $values)];
    }

    /** A list of short texts */
    protected function list(string $text, int $max = 155): array
    {
        return [['type' => 'array', 'items' => ['type' => 'string'], 'description' => $text], 'sometimes|array|max:15', ['*' => "required|string|max:{$max}"]];
    }

    /**
     * A list of objects with text fields.
     *
     * @param  array<string, string>  $fields  name => Laravel rules
     */
    protected function rows(string $text, array $fields): array
    {
        $properties = array_map(fn (string $rules) => ['type' => 'string'] + (preg_match('/\bin:([^|]+)/', $rules, $in) ? ['enum' => explode(',', $in[1])] : []), $fields);
        $required   = array_keys(array_filter($fields, fn (string $rules) => str_starts_with($rules, 'required')));
        $rules      = ['*' => 'array:' . implode(',', array_keys($fields))];
        foreach ($fields as $name => $rule) {
            $rules["*.{$name}"] = $rule;
        }

        return [
            ['type' => 'array', 'items' => ['type' => 'object', 'properties' => $properties, 'required' => $required], 'description' => $text],
            'sometimes|array|max:20',
            $rules,
        ];
    }
}
