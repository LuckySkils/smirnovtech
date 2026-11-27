<?php

namespace Tests\Unit\Ai;

use App\Ai\OpenRouterClient;
use PHPUnit\Framework\TestCase;

/** T7: первый реальный прогон упал с HTTP 400 — провайдер в strict-режиме не принял схему. */
class ProviderSchemaTest extends TestCase
{
    private function schema(): array
    {
        return json_decode(file_get_contents(__DIR__.'/../../../resources/methodology/response.schema.json'), true);
    }

    public function test_provider_schema_has_no_length_pattern_or_count_constraints(): void
    {
        $json = json_encode(OpenRouterClient::forProvider($this->schema()));

        foreach (['maxLength', 'minLength', 'pattern', 'maxItems', 'minItems'] as $k) {
            $this->assertStringNotContainsString("\"{$k}\"", $json);
        }
        $this->assertStringContainsString('"required"', $json);
        $this->assertStringContainsString('"additionalProperties":false', $json);
    }

    public function test_nullable_enum_is_expressed_with_any_of_not_null_in_enum(): void
    {
        $sv = $this->schema()['properties']['scope_violation'];

        $this->assertArrayHasKey('anyOf', $sv);
        $this->assertNotContains(null, $sv['anyOf'][0]['enum']);
        $this->assertSame('null', $sv['anyOf'][1]['type']);
    }
}
