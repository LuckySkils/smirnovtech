<?php

namespace Tests\Feature;

use Tests\TestCase;

/** SPEC §5.0 v1.8 п. 3–4: вид простого режима из config и определения этапов в props. */
class SimpleModePropsTest extends TestCase
{
    private function props(): array
    {
        return $this->get('/')->assertOk()->viewData('page')['props'];
    }

    public function test_simple_mode_view_task(): void
    {
        config(['decomposition.simple_mode_view' => 'task']);

        $this->assertSame('task', $this->props()['simpleModeView']);
    }

    public function test_simple_mode_view_methodology(): void
    {
        config(['decomposition.simple_mode_view' => 'methodology']);

        $this->assertSame('methodology', $this->props()['simpleModeView']);
    }

    public function test_invalid_simple_mode_view_falls_back_to_task(): void
    {
        foreach (['', 'unclear', 'METHODOLOGY_X', null] as $value) {
            config(['decomposition.simple_mode_view' => $value]);

            $this->assertSame('task', $this->props()['simpleModeView'], var_export($value, true));
        }
    }

    public function test_stage_definitions_come_from_file(): void
    {
        $file = json_decode((string) file_get_contents(resource_path('methodology/stage-definitions.json')), true);
        $defs = $this->props()['stageDefinitions'];

        $this->assertSame(['acquisition', 'retention', 'development', 'reactivation'], array_keys($defs));
        foreach ($defs as $stage => $text) {
            $this->assertSame($file[$stage], $text);
            $this->assertNotSame('', $text);
        }
        $this->assertSame('первая покупка нового клиента.', $defs['acquisition']);
        $this->assertSame('клиент долго не покупал и вернулся.', $defs['reactivation']);
    }
}
