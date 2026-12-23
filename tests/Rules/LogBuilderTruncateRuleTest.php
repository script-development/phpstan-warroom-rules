<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Tests\Rules;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use PHPStan\Type\FileTypeMapper;
use ScriptDevelopment\PhpstanWarroomRules\Rules\LogBuilderTruncateRule;

use function sprintf;

/**
 * @extends RuleTestCase<LogBuilderTruncateRule>
 */
final class LogBuilderTruncateRuleTest extends RuleTestCase
{
    private const string PRUNE_HINT = ' If this is a sanctioned retention prune, mark the method `@audit-retention-prune <ADR or ticket key>`.';

    private const string ANONYMISATION_HINT = ' If this is a sanctioned anonymisation, mark the method `@audit-anonymisation <ADR or ticket key>`.';

    private const string KEYLESS_HINT = ' The %s marker on this method names no ADR or ticket key, so it exempts nothing: write `%s <KEY>`.';

    public function testFlagsTruncateLogsViaFacade(): void
    {
        $this->analyse(
            [__DIR__ . '/../Fixtures/LogBuilderTruncateRule/TruncatesLogsViaFacade.php'],
            [
                [
                    self::message("Calling truncate() on table 'audit_logs'"),
                    11,
                ],
            ],
        );
    }

    public function testFlagsTruncateLogsViaConnection(): void
    {
        $this->analyse(
            [__DIR__ . '/../Fixtures/LogBuilderTruncateRule/TruncatesLogsViaConnection.php'],
            [
                [
                    self::message("Calling truncate() on table 'logs'"),
                    11,
                ],
            ],
        );
    }

    public function testFlagsTruncateLogsViaInjectedDb(): void
    {
        $this->analyse(
            [__DIR__ . '/../Fixtures/LogBuilderTruncateRule/TruncatesLogsViaInjectedDb.php'],
            [
                [
                    self::message("Calling truncate() on table 'logs'"),
                    19,
                ],
            ],
        );
    }

    public function testIgnoresTruncateLogsViaEloquentFrom(): void
    {
        // Eloquent's `from()` is not recognised — acceptable miss in the same
        // family as variable table names. Receiver-type gate still passes
        // (Eloquent\Builder), chain walk finds no `table()` call.
        $this->analyse(
            [__DIR__ . '/../Fixtures/LogBuilderTruncateRule/TruncatesLogsViaEloquentBuilder.php'],
            [],
        );
    }

    public function testIgnoresTruncateRegularTable(): void
    {
        $this->analyse(
            [__DIR__ . '/../Fixtures/LogBuilderTruncateRule/TruncatesRegularTable.php'],
            [],
        );
    }

    public function testIgnoresTruncateDynamicTable(): void
    {
        $this->analyse(
            [__DIR__ . '/../Fixtures/LogBuilderTruncateRule/TruncatesDynamicTable.php'],
            [],
        );
    }

    public function testIgnoresTruncateUnrelatedReceiver(): void
    {
        $this->analyse(
            [__DIR__ . '/../Fixtures/LogBuilderTruncateRule/TruncatesUnrelatedReceiver.php'],
            [],
        );
    }

    /**
     * WR-1291. PHP dispatches method names case-insensitively, so an upper- or
     * mixed-case call is read as its lower-case spelling.
     */
    public function testReadsAMethodNameRegardlessOfCase(): void
    {
        $this->analyse(
            [
                __DIR__ . '/../Fixtures/CaseFolding/Global.php',
            ],
            [
                [self::message("Calling TRUNCATE() on table 'logs'"), 26],
            ],
        );
    }

    public function testFlagsEveryWriteOnALogTable(): void
    {
        $this->analyse(
            [__DIR__ . '/../Fixtures/LogBuilderTruncateRule/WritesLogTable.php'],
            [
                [self::message("Calling delete() on table 'audit_logs'", self::PRUNE_HINT), 11],
                [self::message("Calling update() on table 'audit_logs'", self::ANONYMISATION_HINT), 12],
                [self::message("Calling upsert() on table 'audit_logs'", self::ANONYMISATION_HINT), 13],
                [self::message("Calling forceDelete() on table 'audit_logs'", self::PRUNE_HINT), 14],
                [self::message("Calling delete() on table 'audit_logs'", self::PRUNE_HINT), 18],
            ],
        );
    }

    public function testIgnoresEveryWriteOnARegularTable(): void
    {
        $this->analyse([__DIR__ . '/../Fixtures/LogBuilderTruncateRule/WritesRegularTable.php'], []);
    }

    public function testAMarkerExemptsOnlyTheWritesItNamesAndOnlyWithAKey(): void
    {
        $this->analyse(
            [__DIR__ . '/../Fixtures/LogBuilderTruncateRule/MarkedLogTableWrites.php'],
            [
                [self::message("Calling update() on table 'audit_logs'", self::ANONYMISATION_HINT), 35],
                [self::message("Calling truncate() on table 'audit_logs'"), 36],
                [self::message("Calling delete() on table 'audit_logs'", self::PRUNE_HINT), 44],
                [self::message("Calling delete() on table 'audit_logs'", sprintf(self::KEYLESS_HINT, '@audit-retention-prune', '@audit-retention-prune')), 52],
                [self::message("Calling update() on table 'audit_logs'", sprintf(self::KEYLESS_HINT, '@audit-anonymisation', '@audit-anonymisation')), 60],
                [self::message("Calling delete() on table 'audit_logs'", sprintf(self::KEYLESS_HINT, '@audit-retention-prune', '@audit-retention-prune')), 68],
                [self::message("Calling delete() on table 'audit_logs'", self::PRUNE_HINT), 79],
                [self::message("Calling delete() on table 'audit_logs'", sprintf(self::KEYLESS_HINT, '@audit-retention-prune', '@audit-retention-prune')), 87],
                [self::message("Calling delete() on table 'audit_logs'", sprintf(self::KEYLESS_HINT, '@audit-retention-prune', '@audit-retention-prune')), 95],
                [self::message("Calling delete() on table 'audit_logs'", sprintf(self::KEYLESS_HINT, '@audit-retention-prune', '@audit-retention-prune')), 103],
                [self::message("Calling delete() on table 'audit_logs'", sprintf(self::KEYLESS_HINT, '@audit-retention-prune', '@audit-retention-prune')), 111],
            ],
        );
    }

    protected function getRule(): Rule
    {
        return new LogBuilderTruncateRule(self::getContainer()->getByType(FileTypeMapper::class));
    }

    private static function message(string $call, string $hint = ''): string
    {
        return $call . ' modifies a log. Log and audit records are append-only (ADR-0001): record a new entry instead of changing or removing one. '
            . 'The rule matches "log" anywhere in the table name; if this is not a log, ignore logRule.logModification for this path in phpstan.neon.' . $hint;
    }
}
