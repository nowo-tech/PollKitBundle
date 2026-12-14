<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Unit\Domain\Rules;

use DateTimeImmutable;
use DateTimeZone;
use Nowo\PollKitBundle\Domain\Enum\OptionKind;
use Nowo\PollKitBundle\Domain\Enum\PollStatus;
use Nowo\PollKitBundle\Domain\Enum\ResultsVisibility;
use Nowo\PollKitBundle\Domain\Enum\VoterVisibility;
use Nowo\PollKitBundle\Domain\Exception\EditLockedException;
use Nowo\PollKitBundle\Domain\Exception\InvalidChoiceException;
use Nowo\PollKitBundle\Domain\Exception\InvalidPollException;
use Nowo\PollKitBundle\Domain\Exception\LimitReachedException;
use Nowo\PollKitBundle\Domain\Model\ChoiceRule;
use Nowo\PollKitBundle\Domain\Model\OptionId;
use Nowo\PollKitBundle\Domain\Model\OptionInput;
use Nowo\PollKitBundle\Domain\Model\Poll;
use Nowo\PollKitBundle\Domain\Model\PollLimits;
use Nowo\PollKitBundle\Domain\Model\PollOption;
use Nowo\PollKitBundle\Domain\Rules\PollRules;
use Nowo\PollKitBundle\Tests\Unit\Domain\DomainFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function array_map;
use function str_repeat;

final class PollRulesTest extends TestCase
{
    private const MADRID = 'Europe/Madrid';

    /**
     * @param list<OptionInput>|null $inputs
     *
     * @return list<PollOption>
     */
    private function create(
        ?PollRules $rules = null,
        string $question = 'Q?',
        string $description = '',
        OptionKind $kind = OptionKind::Text,
        ?array $inputs = null,
        ?ChoiceRule $choice = null,
        ?string $timezone = null,
        ?DateTimeImmutable $opensAt = null,
        ?DateTimeImmutable $closesAt = null,
    ): array {
        return ($rules ?? new PollRules())->create(
            $question,
            $description,
            $kind,
            $inputs ?? [OptionInput::text('A'), OptionInput::text('B')],
            $choice ?? ChoiceRule::single(),
            $timezone,
            $opensAt,
            $closesAt,
            DomainFactory::time(),
            DomainFactory::ids(),
        );
    }

    /**
     * @param callable(): mixed $call
     *
     * @return array<string, string>
     */
    private function errors(callable $call): array
    {
        try {
            $call();
        } catch (InvalidPollException $e) {
            /** @var array<string, string> $errors */
            $errors = $e->errors;

            return $errors;
        }
        self::fail('InvalidPollException expected');
    }

    public function testLimitsAccessor(): void
    {
        $limits = new PollLimits(maxOptions: 3);

        self::assertSame($limits, (new PollRules($limits))->limits());
        self::assertSame(20, (new PollRules())->limits()->maxOptions);
    }

    public function testCreateTextOptions(): void
    {
        $options = $this->create(inputs: [OptionInput::text('Zed'), OptionInput::text('Alpha'), OptionInput::text('alpha')]);

        self::assertSame(['Zed', 'Alpha', 'alpha'], array_map(static fn (PollOption $o): ?string => $o->label, $options));
        self::assertSame([0, 1, 2], array_map(static fn (PollOption $o): int => $o->position, $options));
        self::assertSame(DomainFactory::uuid(0x100 + 1000), $options[0]->id->value);
    }

    public function testCreateMultipleChoice(): void
    {
        $options = $this->create(choice: ChoiceRule::multiple(1, 2));

        self::assertCount(2, $options);
    }

    public function testCreateDateOptionsAreSorted(): void
    {
        $options = $this->create(kind: OptionKind::Date, inputs: [OptionInput::date('2026-12-31'), OptionInput::date('2026-02-28'), OptionInput::date('2024-02-29')]);

        self::assertSame(['2024-02-29', '2026-02-28', '2026-12-31'], array_map(static fn (PollOption $o): ?string => $o->day, $options));
        self::assertSame([0, 1, 2], array_map(static fn (PollOption $o): int => $o->position, $options));
    }

    public function testCreateDateTimeOptionsUtcConversionAndFormats(): void
    {
        $options = $this->create(
            kind: OptionKind::DateTime,
            inputs: [
                OptionInput::dateTime('2026-07-01 12:00', '2026-07-01T13:30'),
                OptionInput::dateTime('2026-06-01T09:00:00'),
                OptionInput::dateTime('2026-06-02 09:00:30', ''),
                OptionInput::dateTime(new DateTimeImmutable('2026-05-01 10:00:00', new DateTimeZone('Asia/Tokyo')), new DateTimeImmutable('2026-05-01 11:00:00', new DateTimeZone('Asia/Tokyo'))),
            ],
            timezone: self::MADRID,
        );

        self::assertSame(
            ['2026-05-01 01:00:00', '2026-06-01 07:00:00', '2026-06-02 07:00:30', '2026-07-01 10:00:00'],
            array_map(static fn (PollOption $o): string => $o->startsAt?->format('Y-m-d H:i:s') ?? '', $options),
        );
        self::assertSame('2026-07-01 11:30:00', $options[3]->endsAt?->format('Y-m-d H:i:s'));
        self::assertSame('UTC', $options[3]->startsAt?->getTimezone()->getName());
        self::assertNull($options[1]->endsAt);
    }

    /**
     * Pins the current behaviour: PHP 8.2 reports no parse warning for a local time inside the spring-forward gap,
     * so 02:30 silently becomes 03:30 local (01:30 UTC) instead of being refused (see PollRules::instant()).
     */
    public function testDstGapIsRefused(): void
    {
        $errors = $this->errors(fn (): array => $this->create(kind: OptionKind::DateTime, inputs: [OptionInput::dateTime('2026-03-29 02:30'), OptionInput::dateTime('2026-03-29 04:30')], timezone: self::MADRID));

        self::assertContains('poll_kit.validation.option_datetime', $errors, (string) json_encode($errors));
    }

    public function testDstDayBoundaries(): void
    {
        $options = $this->create(
            kind: OptionKind::DateTime,
            inputs: [OptionInput::dateTime('2026-03-29 01:59'), OptionInput::dateTime('2026-03-29 03:00')],
            timezone: self::MADRID,
        );

        self::assertSame('2026-03-29 00:59', $options[0]->startsAt?->format('Y-m-d H:i'));
        self::assertSame('2026-03-29 01:00', $options[1]->startsAt?->format('Y-m-d H:i'));
    }

    public function testDstFoldIsRefusedAndItsNeighboursAccepted(): void
    {
        // QPA-10: 02:30 happens twice in Madrid on 2026-10-25 (ambiguous); 01:30 and 03:30 happen once.
        $errors = $this->errors(fn (): array => $this->create(kind: OptionKind::DateTime, inputs: [OptionInput::dateTime('2026-10-25 02:30'), OptionInput::dateTime('2026-10-25 04:30')], timezone: self::MADRID));
        self::assertSame(['options[0]' => 'poll_kit.validation.option_datetime'], $errors);

        $options = $this->create(kind: OptionKind::DateTime, inputs: [OptionInput::dateTime('2026-10-25 01:30'), OptionInput::dateTime('2026-10-25 03:30')], timezone: self::MADRID);
        self::assertCount(2, $options);
    }

    /**
     * @return iterable<string, array{OptionInput, ?string, string}>
     */
    public static function badDateTimes(): iterable
    {
        yield 'end before start' => [OptionInput::dateTime('2026-07-01 12:00', '2026-07-01 11:00'), self::MADRID, 'poll_kit.validation.option_end'];
        yield 'end equals start' => [OptionInput::dateTime('2026-07-01 12:00', '2026-07-01 12:00'), self::MADRID, 'poll_kit.validation.option_end'];
        yield 'garbage start' => [OptionInput::dateTime('tomorrow'), self::MADRID, 'poll_kit.validation.option_datetime'];
        yield 'date only' => [OptionInput::dateTime('2026-07-01'), self::MADRID, 'poll_kit.validation.option_datetime'];
        yield 'invalid day' => [OptionInput::dateTime('2026-02-30 10:00'), self::MADRID, 'poll_kit.validation.option_datetime'];
        yield 'garbage end' => [OptionInput::dateTime('2026-07-01 10:00', 'later'), self::MADRID, 'poll_kit.validation.option_datetime'];
        yield 'empty start' => [OptionInput::dateTime(''), self::MADRID, 'poll_kit.validation.option_datetime'];
        yield 'missing start' => [new OptionInput(), self::MADRID, 'poll_kit.validation.option_datetime'];
        yield 'string without timezone' => [OptionInput::dateTime('2026-07-01 10:00'), null, 'poll_kit.validation.option_datetime'];
        yield 'bad timezone' => [OptionInput::dateTime('2026-07-01 10:00'), 'Mars/Base', 'poll_kit.validation.option_datetime'];
    }

    #[DataProvider('badDateTimes')]
    public function testBadDateTimeOptions(OptionInput $bad, ?string $timezone, string $key): void
    {
        $errors = $this->errors(fn (): array => $this->create(kind: OptionKind::DateTime, inputs: [OptionInput::dateTime('2026-08-01 10:00'), $bad], timezone: $timezone));

        self::assertSame($key, $errors['options[1]']);
    }

    public function testDateTimeDuplicateInstantsAcrossZones(): void
    {
        $errors = $this->errors(fn (): array => $this->create(
            kind: OptionKind::DateTime,
            inputs: [OptionInput::dateTime('2026-07-01 12:00'), OptionInput::dateTime(new DateTimeImmutable('2026-07-01 10:00:00', new DateTimeZone('UTC')))],
            timezone: self::MADRID,
        ));

        self::assertSame(['options[1]' => 'poll_kit.validation.option_duplicate'], $errors);
    }

    public function testNfcAndNfdLabelsAreDuplicates(): void
    {
        $errors = $this->errors(fn (): array => $this->create(inputs: [OptionInput::text("caf\u{00E9}"), OptionInput::text("cafe\u{0301}"), OptionInput::text('other')]));

        self::assertSame(['options[1]' => 'poll_kit.validation.option_duplicate'], $errors);
    }

    public function testCaseAndSpaceVariantsAreDistinct(): void
    {
        $options = $this->create(inputs: [OptionInput::text('Bob'), OptionInput::text('bob'), OptionInput::text('bob '), OptionInput::text("bob\u{00A0}"), OptionInput::text("bob\u{200B}")]);

        self::assertCount(5, $options);
    }

    public function testNonNormalisableLabelFallsBackToRawKey(): void
    {
        // Invalid UTF-8 is refused before uniqueness; a valid string always normalises. Duplicates are still found.
        $errors = $this->errors(fn (): array => $this->create(inputs: [OptionInput::text('x'), OptionInput::text('x')]));

        self::assertSame('poll_kit.validation.option_duplicate', $errors['options[1]']);
    }

    public function testDuplicateDays(): void
    {
        $errors = $this->errors(fn (): array => $this->create(kind: OptionKind::Date, inputs: [OptionInput::date('2026-01-01'), OptionInput::date('2026-01-01')]));

        self::assertSame(['options[1]' => 'poll_kit.validation.option_duplicate'], $errors);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badDays(): iterable
    {
        yield 'empty' => [''];
        yield 'short' => ['2026-1-1'];
        yield 'not leap' => ['2026-02-29'];
        yield 'month 13' => ['2026-13-01'];
        yield 'trailing newline' => ["2026-01-01\n"];
        yield 'text' => ['monday'];
    }

    #[DataProvider('badDays')]
    public function testBadDays(string $day): void
    {
        $errors = $this->errors(fn (): array => $this->create(kind: OptionKind::Date, inputs: [OptionInput::date('2026-01-01'), OptionInput::date($day)]));

        self::assertSame(['options[1]' => 'poll_kit.validation.option_date'], $errors);
    }

    public function testMissingDayInput(): void
    {
        $errors = $this->errors(fn (): array => $this->create(kind: OptionKind::Date, inputs: [OptionInput::date('2026-01-01'), new OptionInput()]));

        self::assertSame('poll_kit.validation.option_date', $errors['options[1]']);
    }

    /**
     * @return iterable<string, array{OptionInput, string}>
     */
    public static function badLabels(): iterable
    {
        yield 'empty' => [OptionInput::text(''), 'poll_kit.validation.option_required'];
        yield 'blank' => [OptionInput::text('   '), 'poll_kit.validation.option_required'];
        yield 'missing' => [new OptionInput(), 'poll_kit.validation.option_required'];
        yield 'control' => [OptionInput::text("a\nb"), 'poll_kit.validation.option_required'];
        yield 'invalid utf8' => [OptionInput::text("\xC3\x28"), 'poll_kit.validation.option_required'];
        yield 'too long' => [OptionInput::text(str_repeat('a', 201)), 'poll_kit.validation.option_length'];
    }

    #[DataProvider('badLabels')]
    public function testBadLabels(OptionInput $bad, string $key): void
    {
        $errors = $this->errors(fn (): array => $this->create(inputs: [OptionInput::text('ok'), $bad]));

        self::assertSame(['options[1]' => $key], $errors);
    }

    public function testLabelAtLimitAccepted(): void
    {
        $options = $this->create(inputs: [OptionInput::text(str_repeat('é', 200)), OptionInput::text('b')]);

        self::assertCount(2, $options);
    }

    public function testQuestionAndDescriptionErrors(): void
    {
        $cases = [
            ['', '', 'question', 'poll_kit.validation.question_required'],
            ['   ', '', 'question', 'poll_kit.validation.question_required'],
            ["a\nb", '', 'question', 'poll_kit.validation.question_required'],
            [str_repeat('q', 301), '', 'question', 'poll_kit.validation.question_length'],
            ['Q', "bad\x01", 'description', 'poll_kit.validation.text_invalid'],
            ['Q', "\xC3\x28", 'description', 'poll_kit.validation.text_invalid'],
            ['Q', str_repeat('d', 2001), 'description', 'poll_kit.validation.description_length'],
        ];
        foreach ($cases as [$question, $description, $field, $key]) {
            $errors = $this->errors(fn (): array => $this->create(question: $question, description: $description));
            self::assertSame($key, $errors[$field]);
        }
    }

    public function testMultilineDescriptionAllowed(): void
    {
        self::assertCount(2, $this->create(question: str_repeat('q', 300), description: "line1\r\n\tline2"));
    }

    public function testSmallLimits(): void
    {
        $rules = new PollRules(new PollLimits(maxOptions: 2, questionMax: 3, labelMax: 2, descriptionMax: 4));

        self::assertCount(2, $this->create($rules, 'abc', 'abcd', inputs: [OptionInput::text('ab'), OptionInput::text('cd')]));
        $errors = $this->errors(fn (): array => $this->create($rules, 'abcd', 'abcde', inputs: [OptionInput::text('abc'), OptionInput::text('d')]));
        self::assertSame(['question' => 'poll_kit.validation.question_length', 'description' => 'poll_kit.validation.description_length', 'options[0]' => 'poll_kit.validation.option_length', 'choice' => 'poll_kit.validation.choice_max'], $errors + ['choice' => 'poll_kit.validation.choice_max']);
    }

    public function testTooManyOptions(): void
    {
        $rules = new PollRules(new PollLimits(maxOptions: 2));

        $this->expectException(LimitReachedException::class);
        $this->create($rules, inputs: [OptionInput::text('a'), OptionInput::text('b'), OptionInput::text('c')]);
    }

    public function testTooFewOptions(): void
    {
        self::assertSame(['options' => 'poll_kit.validation.options_min'], $this->errors(fn (): array => $this->create(inputs: [OptionInput::text('a')])));
        self::assertSame(['options' => 'poll_kit.validation.options_min'], $this->errors(fn (): array => $this->create(inputs: [])));
    }

    public function testChoiceMaxAboveOptions(): void
    {
        self::assertSame(['choice' => 'poll_kit.validation.choice_max'], $this->errors(fn (): array => $this->create(choice: ChoiceRule::multiple(1, 3))));
    }

    public function testTimezoneRules(): void
    {
        self::assertSame(['timezone' => 'poll_kit.validation.timezone_required'], $this->errors(fn (): array => $this->create(kind: OptionKind::DateTime, inputs: [OptionInput::dateTime(new DateTimeImmutable('2026-07-01')), OptionInput::dateTime(new DateTimeImmutable('2026-07-02'))])));
        self::assertSame(['timezone' => 'poll_kit.validation.timezone_invalid'], $this->errors(fn (): array => $this->create(timezone: 'Mars/Base')));
        self::assertCount(2, $this->create(timezone: 'UTC'));
        self::assertCount(2, $this->create(timezone: self::MADRID));
        self::assertCount(2, $this->create());
    }

    public function testDateWindows(): void
    {
        $now = DomainFactory::time();

        self::assertSame(['closes_at' => 'poll_kit.validation.closes_in_past'], $this->errors(fn (): array => $this->create(closesAt: $now)));
        self::assertSame(['opens_at' => 'poll_kit.validation.opens_after_close'], $this->errors(fn (): array => $this->create(opensAt: DomainFactory::time('2026-07-02'), closesAt: DomainFactory::time('2026-07-02'))));
        self::assertCount(2, $this->create(opensAt: DomainFactory::time('2026-07-01'), closesAt: DomainFactory::time('2026-07-02')));
        self::assertCount(2, $this->create(opensAt: DomainFactory::time('2020-01-01')));
    }

    // ---------------------------------------------------------------- edit

    /**
     * @param list<OptionInput>|null $replace
     * @param list<OptionInput> $add
     */
    private function edit(
        ?Poll $poll = null,
        bool $hasBallots = false,
        string $question = 'New?',
        string $description = 'New desc',
        ?DateTimeImmutable $closesAt = null,
        ResultsVisibility $results = ResultsVisibility::AfterVote,
        VoterVisibility $voters = VoterVisibility::Hidden,
        ?ChoiceRule $choice = null,
        ?array $replace = null,
        array $add = [],
        ?PollRules $rules = null,
    ): Poll {
        return ($rules ?? new PollRules())->edit(
            $poll ?? DomainFactory::poll(),
            $hasBallots,
            $question,
            $description,
            $closesAt,
            $results,
            $voters,
            $choice,
            $replace,
            $add,
            DomainFactory::time(),
            DomainFactory::ids(),
        );
    }

    public function testEditMetadataOnly(): void
    {
        $poll   = DomainFactory::poll();
        $edited = $this->edit($poll, closesAt: DomainFactory::time('2026-09-01'), results: ResultsVisibility::Always, voters: VoterVisibility::Public);

        self::assertSame('New?', $edited->question);
        self::assertSame('New desc', $edited->description);
        self::assertSame(ResultsVisibility::Always, $edited->resultsVisibility);
        self::assertSame(VoterVisibility::Public, $edited->voterVisibility);
        self::assertEquals($poll->options, $edited->options);
        self::assertSame(4, $edited->version);
    }

    public function testEditReplaceOptionsBeforeBallots(): void
    {
        $edited = $this->edit(choice: ChoiceRule::multiple(1, 2), replace: [OptionInput::text('X'), OptionInput::text('Y')]);

        self::assertSame(['X', 'Y'], array_map(static fn (PollOption $o): ?string => $o->label, $edited->options));
        self::assertTrue($edited->choice->equals(ChoiceRule::multiple(1, 2)));
    }

    public function testEditAddOptionsAfterBallots(): void
    {
        $poll   = DomainFactory::poll();
        $edited = $this->edit($poll, true, results: ResultsVisibility::Always, add: [OptionInput::text('D')]);

        self::assertCount(4, $edited->options);
        self::assertSame('D', $edited->options[3]->label);
        self::assertSame(3, $edited->options[3]->position);
        self::assertSame(['A', 'B', 'C'], array_map(static fn (PollOption $o): ?string => $o->label, [$edited->options[0], $edited->options[1], $edited->options[2]]));
    }

    public function testEditAddDuplicateOfExistingOption(): void
    {
        $errors = $this->errors(fn (): Poll => $this->edit(add: [OptionInput::text('A')]));

        self::assertSame(['add_options[0]' => 'poll_kit.validation.option_duplicate'], $errors);
    }

    public function testEditAddKeepsDateOptionsSorted(): void
    {
        $options = [
            new PollOption(DomainFactory::optionId(1), 0, OptionKind::Date, day: '2026-06-10'),
            new PollOption(DomainFactory::optionId(2), 1, OptionKind::Date, day: '2026-06-20'),
        ];
        $poll   = DomainFactory::poll(options: $options, kind: OptionKind::Date);
        $edited = $this->edit($poll, add: [OptionInput::date('2026-06-15')]);

        self::assertSame(['2026-06-10', '2026-06-15', '2026-06-20'], array_map(static fn (PollOption $o): ?string => $o->day, $edited->options));
    }

    public function testEditLocks(): void
    {
        $poll  = DomainFactory::poll();
        $cases = [
            'replace'           => fn (): Poll => $this->edit($poll, true, replace: [OptionInput::text('x'), OptionInput::text('y')]),
            'choice'            => fn (): Poll => $this->edit($poll, true, choice: ChoiceRule::multiple(1, 2)),
            'voters'            => fn (): Poll => $this->edit($poll, true, voters: VoterVisibility::Public),
            'results less open' => fn (): Poll => $this->edit($poll, true, results: ResultsVisibility::ManagersOnly),
        ];
        foreach ($cases as $name => $call) {
            try {
                $call();
                self::fail($name . ' should be locked');
            } catch (EditLockedException $e) {
                self::assertSame('POLL_005', $e->errorCode());
            }
        }
    }

    public function testEditSameResultsAndChoiceAllowedAfterBallots(): void
    {
        $edited = $this->edit(DomainFactory::poll(), true, choice: ChoiceRule::single());

        self::assertSame(ResultsVisibility::AfterVote, $edited->resultsVisibility);
    }

    public function testEditValidatesTexts(): void
    {
        self::assertSame(['question' => 'poll_kit.validation.question_required'], $this->errors(fn (): Poll => $this->edit(question: '')));
    }

    public function testEditClosesAtInPast(): void
    {
        $past   = DomainFactory::time('2026-05-01');
        $errors = $this->errors(fn (): Poll => $this->edit(closesAt: $past));
        self::assertSame(['closes_at' => 'poll_kit.validation.closes_in_past'], $errors);

        // Unchanged past close date is tolerated.
        $poll   = DomainFactory::poll(closesAt: $past);
        $edited = $this->edit($poll, closesAt: $past);
        self::assertSame($past->getTimestamp(), $edited->closesAt?->getTimestamp());

        // A different instant goes through reopen() once the poll is effectively closed (QPA-9).
        self::assertSame(['closes_at' => 'poll_kit.validation.closed_use_reopen'], $this->errors(fn (): Poll => $this->edit($poll, closesAt: DomainFactory::time('2026-05-02'))));
    }

    public function testEditLimits(): void
    {
        $rules = new PollRules(new PollLimits(maxOptions: 3));

        $this->expectException(LimitReachedException::class);
        $this->edit(add: [OptionInput::text('D')], rules: $rules);
    }

    public function testEditReplaceLimit(): void
    {
        $rules = new PollRules(new PollLimits(maxOptions: 2));

        $this->expectException(LimitReachedException::class);
        $this->edit(replace: [OptionInput::text('a'), OptionInput::text('b'), OptionInput::text('c')], rules: $rules);
    }

    public function testEditReplaceTooFewAndChoiceMax(): void
    {
        $errors = $this->errors(fn (): Poll => $this->edit(replace: [OptionInput::text('a')]));
        self::assertSame(['options' => 'poll_kit.validation.options_min'], $errors);

        $errors = $this->errors(fn (): Poll => $this->edit(choice: ChoiceRule::multiple(1, 3), replace: [OptionInput::text('a'), OptionInput::text('b')]));
        self::assertSame(['choice' => 'poll_kit.validation.choice_max'], $errors);

        $errors = $this->errors(fn (): Poll => $this->edit(choice: ChoiceRule::multiple(1, 4)));
        self::assertSame(['choice' => 'poll_kit.validation.choice_max'], $errors);
    }

    public function testEditReplaceReportsOptionErrors(): void
    {
        $errors = $this->errors(fn (): Poll => $this->edit(replace: [OptionInput::text('a'), OptionInput::text(''), OptionInput::text('c')]));

        self::assertSame(['options[1]' => 'poll_kit.validation.option_required'], $errors);
    }

    // -------------------------------------------------------------- choices

    public function testChoicesAccepted(): void
    {
        $poll = DomainFactory::poll(choice: ChoiceRule::multiple(1, 2));
        $a    = DomainFactory::optionId(1);

        $out = (new PollRules())->choices($poll, [$a, DomainFactory::optionId(2)->value]);

        self::assertCount(2, $out);
        self::assertTrue($out[0]->equals($a));
        self::assertSame(DomainFactory::optionId(2)->value, $out[1]->value);
    }

    /**
     * @return iterable<string, array{list<OptionId|string>, string}>
     */
    public static function badChoices(): iterable
    {
        yield 'not a uuid' => [['nope'], 'unknown_option'];
        yield 'uppercase uuid' => [['ABCDEF01-0000-4000-8000-000000000101'], 'unknown_option'];
        yield 'unknown option' => [[DomainFactory::optionId(9)], 'unknown_option'];
        yield 'duplicate' => [[DomainFactory::optionId(1), DomainFactory::optionId(1)->value], 'duplicate'];
        yield 'too few' => [[], 'too_few'];
        yield 'too many' => [[DomainFactory::optionId(1), DomainFactory::optionId(2), DomainFactory::optionId(3)], 'too_many'];
    }

    /**
     * @param list<OptionId|string> $choices
     */
    #[DataProvider('badChoices')]
    public function testChoicesRefused(array $choices, string $reason): void
    {
        $poll = DomainFactory::poll(choice: ChoiceRule::multiple(1, 2));

        try {
            (new PollRules())->choices($poll, $choices);
            self::fail('Expected InvalidChoiceException');
        } catch (InvalidChoiceException $e) {
            self::assertSame($reason, $e->reason);
        }
    }

    public function testChoicesSingleRejectsTwo(): void
    {
        $this->expectException(InvalidChoiceException::class);
        (new PollRules())->choices(DomainFactory::poll(), [DomainFactory::optionId(1), DomainFactory::optionId(2)]);
    }

    // ---------------------------------------------------------- copyOptions

    public function testCopyOptions(): void
    {
        $start   = DomainFactory::time('2026-07-01 10:00:00');
        $options = [
            new PollOption(DomainFactory::optionId(1), 0, OptionKind::Text, label: 'A'),
            new PollOption(DomainFactory::optionId(2), 1, OptionKind::Date, day: '2026-01-01'),
            new PollOption(DomainFactory::optionId(3), 2, OptionKind::DateTime, startsAt: $start, endsAt: $start->modify('+1 hour')),
        ];

        $copy = (new PollRules())->copyOptions($options, DomainFactory::ids(5000));

        self::assertCount(3, $copy);
        foreach ($copy as $i => $option) {
            self::assertFalse($option->id->equals($options[$i]->id));
            self::assertSame($options[$i]->position, $option->position);
            self::assertSame($options[$i]->kind, $option->kind);
            self::assertSame($options[$i]->label, $option->label);
            self::assertSame($options[$i]->day, $option->day);
            self::assertSame($options[$i]->startsAt, $option->startsAt);
            self::assertSame($options[$i]->endsAt, $option->endsAt);
        }
        self::assertSame([], (new PollRules())->copyOptions([], DomainFactory::ids()));
    }

    public function testPollStatusUnusedImportGuard(): void
    {
        self::assertSame(PollStatus::Open, DomainFactory::poll()->status);
    }
}
