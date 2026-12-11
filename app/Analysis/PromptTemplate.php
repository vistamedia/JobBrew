<?php

namespace App\Analysis;

use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * A versioned prompt of resources/prompts (specification): Markdown with a
 * "version" line in its header, and {{placeholders}} filled at the time of the
 * call. Its JSON schema sits next to it (name.schema.json). The master profile
 * is injected, never written in these files.
 */
final readonly class PromptTemplate
{
    /**
     * @param  array<string, mixed>  $schema
     */
    private function __construct(
        public string $name,
        public string $version,
        public string $body,
        public array $schema,
    ) {}

    public static function load(string $name): self
    {
        $path = resource_path("prompts/{$name}.md");
        $content = File::get($path);

        if (preg_match('/\A---\n(.*?)\n---\n(.*)\z/s', $content, $match) !== 1 || preg_match('/^version:\s*(\S+)\s*$/m', $match[1], $version) !== 1) {
            throw new RuntimeException("Le prompt {$path} n'a pas d'en-tête avec sa version.");
        }

        $schema = json_decode(File::get(resource_path("prompts/{$name}.schema.json")), true, flags: JSON_THROW_ON_ERROR);

        return new self($name, $version[1], trim($match[2])."\n", $schema);
    }

    /**
     * @param  array<string, string>  $values
     */
    public function render(array $values = []): string
    {
        $text = $this->body;

        foreach ($values as $name => $value) {
            $text = str_replace('{{'.$name.'}}', $value, $text);
        }

        if (preg_match('/\{\{\s*[a-z_]+\s*\}\}/', $text, $missing) === 1) {
            throw new RuntimeException("Le prompt {$this->name} attend une valeur pour {$missing[0]}.");
        }

        return $text;
    }
}
