<?php

namespace Shirahcan\QaKit\Tests;

use PHPUnit\Framework\TestCase;
use Shirahcan\QaKit\Flows\FlowDefinition;

/** A tester-facing flow: a story in scenes, each proving unit checks (Portify plan flow-tester-passes-2026-12-09, 01a). */
class FlowDefinitionTest extends TestCase
{
    /** @return array<string, mixed> */
    private function raw(array $change = []): array
    {
        return array_replace([
            'key' => 'client.upload-a-passport-that-is-sent-back',
            'kind' => 'mini',
            'audience' => 'client',
            'title' => 'A client uploads a passport that is sent back, and fixes it',
            'story' => 'Ana uploads her passport, it is sent back, and she replaces it.',
            'persona' => ['name' => 'Ana Lima', 'who' => 'a client on a study permit case'],
            'minutes' => 8,
            'scenes' => [
                ['id' => 'upload', 'title' => 'Ana uploads her passport', 'as' => 'client', 'where' => '/client/cases/{case}/journey',
                    'do' => ['Drag in the passport'], 'see' => ['It shows as uploaded'], 'ux' => ['Was it clear where to put it?'],
                    'proves' => ['casework.documents#a-consultant-approves-a-clients-checklist-file']],
                ['id' => 'sent-back', 'title' => 'It is sent back', 'as' => 'client', 'proves' => [
                    'behaviour:casework.documents#a-checklist-file-sent-back-for-changes-asks-the-client-again',
                    'casework.documents#a-consultant-approves-a-clients-checklist-file']],
            ],
        ], $change);
    }

    private function refused(array $raw, string $words): void
    {
        try {
            FlowDefinition::fromArray($raw, 'flows/client/x.yaml');
            $this->fail("accepted, expected a refusal naming {$words}");
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('flows/client/x.yaml', $e->getMessage());
            $this->assertStringContainsString($words, $e->getMessage());
        }
    }

    public function test_a_valid_flow_loads_with_its_scenes_and_dependencies(): void
    {
        $flow = FlowDefinition::fromArray($this->raw(), 'flows/client/x.yaml');

        $this->assertSame('client.upload-a-passport-that-is-sent-back', $flow->key);
        $this->assertSame(['upload', 'sent-back'], array_column($flow->scenes, 'id'));
        $this->assertSame('flow:client.upload-a-passport-that-is-sent-back', $flow->unitKey());
        // Normalised to the register's check keys, once each.
        $this->assertSame([
            'behaviour:casework.documents#a-consultant-approves-a-clients-checklist-file',
            'behaviour:casework.documents#a-checklist-file-sent-back-for-changes-asks-the-client-again',
        ], $flow->dependencies());
        $this->assertSame(['behaviour:casework.documents#a-consultant-approves-a-clients-checklist-file'], $flow->scenes[0]['proves']);
        $this->assertFalse($flow->paused());
    }

    public function test_what_a_flow_file_must_be(): void
    {
        $this->refused($this->raw(['key' => 'Upload Passport']), 'key');
        $this->refused($this->raw(['kind' => 'epic']), 'kind');
        $this->refused($this->raw(['audience' => 'robot']), 'audience');
        $this->refused($this->raw(['scenes' => []]), 'scenes');
        $this->refused($this->raw(['minutes' => 20]), 'minutes');
        $this->refused($this->raw(['composes' => ['client.other']]), 'composes');
        $this->refused($this->raw(['status' => 'paused']), 'paused_note');

        $dup = $this->raw();
        $dup['scenes'][1]['id'] = 'upload';
        $this->refused($dup, 'upload');

        $none = $this->raw();
        $none['scenes'][1]['proves'] = [];
        $this->refused($none, 'proves');

        $badId = $this->raw();
        $badId['scenes'][0]['id'] = 'Upload It';
        $this->refused($badId, 'scene id');
    }

    public function test_a_journey_composes_minis_and_a_paused_flow_says_why(): void
    {
        $journey = FlowDefinition::fromArray($this->raw(['kind' => 'journey', 'minutes' => 45, 'composes' => ['client.pay-for-your-package']]), 'f.yaml');
        $this->assertSame(['client.pay-for-your-package'], $journey->composes);

        $paused = FlowDefinition::fromArray($this->raw(['status' => 'paused', 'paused_note' => 'LMIA overhaul']), 'f.yaml');
        $this->assertTrue($paused->paused());
        $this->assertSame('LMIA overhaul', $paused->pausedNote);
    }
}
