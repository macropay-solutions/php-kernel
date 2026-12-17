<?php

namespace MacropaySolutions\Kernel\Tests\Prompts;

use MacropaySolutions\Prompts\Key;
use MacropaySolutions\Prompts\Note;
use MacropaySolutions\Prompts\Prompt;
use MacropaySolutions\Prompts\SelectPrompt;
use MacropaySolutions\Prompts\Table;
use PHPUnit\Framework\TestCase;

class PromptsControlSequencesTest extends TestCase
{
    private const EVIL = "row\e]0;PWNED\x07\e[2J\e[1;1H\ec\x08\x1b]8;;http://x\e\\\xc2\x9b31m\rend";

    protected function tearDown(): void
    {
        \Mockery::close();

        parent::tearDown();
    }

    public function test_select_option_labels_lose_control_sequences_but_keep_styling(): void
    {
        Prompt::fake([Key::ENTER]);

        (new SelectPrompt('Pick', [self::EVIL, 'b']))->prompt();

        $this->assertClean(Prompt::content());
        Prompt::assertOutputContains("\e[36m");
        Prompt::assertStrippedOutputContains('row');
        Prompt::assertStrippedOutputContains('end');
    }

    public function test_table_cells_lose_control_sequences(): void
    {
        Prompt::fake();

        (new Table(['h'], [[self::EVIL]]))->display();

        $this->assertClean(Prompt::content());
        Prompt::assertStrippedOutputContains('row31mend');
    }

    public function test_note_messages_lose_control_sequences_but_keep_lines_and_colors(): void
    {
        Prompt::fake();

        (new Note(self::EVIL . "\nsecond\tline", 'info'))->display();

        $this->assertClean(Prompt::content());
        Prompt::assertOutputContains("\e[32m");
        Prompt::assertStrippedOutputContains("second\tline");
    }

    public function test_strip_control_sequences_keeps_sgr_and_text(): void
    {
        $this->assertSame(
            "\e[1mbold\e[22m\n\ta\e[38;5;208mb\e[0m",
            Prompt::stripControlSequences("\e[1mbold\e[22m\n\ta\e[38;5;208mb\e[0m\e[?25l\x07")
        );
    }

    private function assertClean(string $output): void
    {
        $withoutSgr = \preg_replace('/\e\[(?:[0-9;:]*m|\?25[lh]|\d+[AG]|J)/', '', $output);

        $this->assertStringNotContainsString("\e", $withoutSgr);
        $this->assertStringNotContainsString("\x07", $output);
        $this->assertStringNotContainsString("\x08", $output);
        $this->assertStringNotContainsString("\r", $output);
        $this->assertStringNotContainsString("\xc2\x9b", $output);
        $this->assertStringNotContainsString('PWNED', $output);
        $this->assertStringNotContainsString('http://x', $output);
    }
}
