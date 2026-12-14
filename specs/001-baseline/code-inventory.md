# Code inventory — 100% traceability

**Baseline spec**: [`spec.md`](spec.md)  
**Package**: `nowo-tech/poll-kit-bundle`  
**Last audited**: 2026-12-13 (0.1.0, unreleased)

Scope: every file under `src/` (PHP classes, interfaces and enums, the four Doctrine XML mappings, the Twig templates,
the translation catalogues). Audit command: `find src -type f | wc -l` → **144**. Requirement IDs are defined in
[`spec.md`](spec.md#functional-requirements).

| Source file | Spec section | Requirement IDs |
| --- | --- | --- |
| `src/Application/Command/CreatePoll.php` | Polls and options | FR-POLL-001, FR-POLL-002 |
| `src/Application/Command/EditPoll.php` | Polls and options | FR-POLL-003 |
| `src/Application/PollAccess.php` | Access | FR-ACCESS-001, FR-ACCESS-003 |
| `src/Application/PollEffects.php` | Events and audit | FR-EVENT-001, FR-AUDIT-001, FR-TALLY-002 |
| `src/Application/PollKitSettings.php` | Bundle and DI | FR-BUNDLE-001, FR-BUNDLE-002 |
| `src/Application/PollOperations.php` | Operations | FR-POLL-001, FR-POLL-002, FR-POLL-003, FR-BALLOT-001, FR-BALLOT-002, FR-GDPR-001 |
| `src/Application/PollQueries.php` | Queries and results | FR-QUERY-001, FR-RESULTS-001, FR-TALLY-001 |
| `src/Application/Read/BallotReceipt.php` | Ballots and tallies | FR-BALLOT-001 |
| `src/Application/Read/ForgetResult.php` | GDPR | FR-GDPR-001 |
| `src/Application/Read/PollDetails.php` | Queries and results | FR-QUERY-001 |
| `src/Application/Read/PollPage.php` | Queries and results | FR-QUERY-001 |
| `src/Application/Read/PollResults.php` | Queries and results | FR-RESULTS-001 |
| `src/Application/Read/PollSummary.php` | Queries and results | FR-QUERY-001 |
| `src/Application/Read/PurgeResult.php` | GDPR | FR-GDPR-001 |
| `src/Application/Read/ResultRow.php` | Ballots and tallies | FR-TALLY-001 |
| `src/Application/Read/VoterPage.php` | Queries and results | FR-QUERY-001 |
| `src/Bridge/AuditKit/AuditKitPollAuditSink.php` | Events and audit | FR-AUDIT-001 |
| `src/Bridge/RelativeTime/RelativeTimeBridge.php` | Bridges | FR-BRIDGE-001 |
| `src/Domain/Audit/PollAuditRecord.php` | Events and audit | FR-AUDIT-001 |
| `src/Domain/Enum/Channel.php` | Identifiers | FR-ID-001 |
| `src/Domain/Enum/ChoiceMode.php` | Polls and options | FR-POLL-001, FR-POLL-002 |
| `src/Domain/Enum/CloseReason.php` | Events and audit | FR-EVENT-001 |
| `src/Domain/Enum/OptionKind.php` | Polls and options | FR-OPTION-001 |
| `src/Domain/Enum/PollAction.php` | Access | FR-ACCESS-001, FR-ACCESS-003 |
| `src/Domain/Enum/PollStatus.php` | Polls and options | FR-POLL-001, FR-POLL-002 |
| `src/Domain/Enum/ResultsVisibility.php` | Queries and results | FR-RESULTS-001 |
| `src/Domain/Enum/VoterVisibility.php` | Queries and results | FR-RESULTS-001 |
| `src/Domain/Event/BallotCastEvent.php` | Events and audit | FR-EVENT-001 |
| `src/Domain/Event/BallotWithdrawnEvent.php` | Events and audit | FR-EVENT-001 |
| `src/Domain/Event/BallotsResetEvent.php` | Events and audit | FR-EVENT-001 |
| `src/Domain/Event/PollClosedEvent.php` | Events and audit | FR-EVENT-001 |
| `src/Domain/Event/PollCreatedEvent.php` | Events and audit | FR-EVENT-001 |
| `src/Domain/Event/PollDeletedEvent.php` | Events and audit | FR-EVENT-001 |
| `src/Domain/Event/PollOpenedEvent.php` | Events and audit | FR-EVENT-001 |
| `src/Domain/Event/PollReopenedEvent.php` | Events and audit | FR-EVENT-001 |
| `src/Domain/Event/PollUpdatedEvent.php` | Events and audit | FR-EVENT-001 |
| `src/Domain/Event/SubjectPurgedEvent.php` | Events and audit | FR-EVENT-001 |
| `src/Domain/Exception/AccessDeniedException.php` | Errors | FR-ERR-001 |
| `src/Domain/Exception/EditLockedException.php` | Errors | FR-ERR-001 |
| `src/Domain/Exception/InvalidChoiceException.php` | Errors | FR-ERR-001 |
| `src/Domain/Exception/InvalidPollException.php` | Errors | FR-ERR-001 |
| `src/Domain/Exception/InvalidValueException.php` | Errors | FR-ERR-001 |
| `src/Domain/Exception/LimitReachedException.php` | Errors | FR-ERR-001 |
| `src/Domain/Exception/PollKitException.php` | Errors | FR-ERR-001 |
| `src/Domain/Exception/PollNotFoundException.php` | Errors | FR-ERR-001 |
| `src/Domain/Exception/PollNotOpenException.php` | Errors | FR-ERR-001 |
| `src/Domain/Exception/StaleVersionException.php` | Errors | FR-ERR-001 |
| `src/Domain/Model/ActorRef.php` | Identifiers | FR-ID-001 |
| `src/Domain/Model/Ballot.php` | Ballots and tallies | FR-BALLOT-001 |
| `src/Domain/Model/BallotId.php` | Identifiers | FR-ID-001 |
| `src/Domain/Model/ChoiceRule.php` | Polls and options | FR-POLL-001, FR-POLL-002 |
| `src/Domain/Model/ExactText.php` | Identifiers | FR-ID-001 |
| `src/Domain/Model/OptionId.php` | Identifiers | FR-ID-001 |
| `src/Domain/Model/OptionInput.php` | Polls and options | FR-OPTION-001 |
| `src/Domain/Model/Poll.php` | Polls and options | FR-POLL-001, FR-POLL-002 |
| `src/Domain/Model/PollId.php` | Identifiers | FR-ID-001 |
| `src/Domain/Model/PollLimits.php` | Polls and options | FR-POLL-001, FR-POLL-002 |
| `src/Domain/Model/PollOption.php` | Polls and options | FR-OPTION-001 |
| `src/Domain/Model/PollView.php` | Polls and options | FR-POLL-001, FR-POLL-002 |
| `src/Domain/Model/ResolvedSubject.php` | Queries and results | FR-QUERY-001 |
| `src/Domain/Model/SubjectRef.php` | Identifiers | FR-ID-001 |
| `src/Domain/Model/Tally.php` | Ballots and tallies | FR-TALLY-001 |
| `src/Domain/Model/VoterDisplay.php` | Queries and results | FR-QUERY-001 |
| `src/Domain/Model/VoterRef.php` | Identifiers | FR-ID-001 |
| `src/Domain/Port/IdGeneratorInterface.php` | Storage | FR-STORAGE-001 |
| `src/Domain/Port/PollAccessCheckerInterface.php` | Access | FR-ACCESS-001 |
| `src/Domain/Port/PollAccessGateInterface.php` | Access | FR-ACCESS-001, FR-ACCESS-003 |
| `src/Domain/Port/PollActorResolverInterface.php` | Access | FR-ACCESS-001, FR-ACCESS-003 |
| `src/Domain/Port/PollAuditSinkInterface.php` | Events and audit | FR-AUDIT-001 |
| `src/Domain/Port/PollStoreInterface.php` | Storage | FR-STORAGE-001 |
| `src/Domain/Port/PollSubjectResolverInterface.php` | Queries and results | FR-QUERY-001 |
| `src/Domain/Port/PollVoterDirectoryInterface.php` | Queries and results | FR-QUERY-001 |
| `src/Domain/Port/RelativeTimeInterface.php` | Bridges | FR-BRIDGE-001 |
| `src/Domain/Port/TallyCacheInterface.php` | Ballots and tallies | FR-TALLY-002 |
| `src/Domain/Port/WriteRunnerInterface.php` | Concurrency | FR-CONC-001 |
| `src/Domain/Rules/PollRules.php` | Polls and options | FR-POLL-001, FR-POLL-003, FR-OPTION-001, FR-BALLOT-001 |
| `src/Infrastructure/Dbal/AfterCommit/AfterCommitBoundaryListener.php` | Concurrency | FR-CONC-001 |
| `src/Infrastructure/Dbal/AfterCommit/AfterCommitConnection.php` | Concurrency | FR-CONC-001 |
| `src/Infrastructure/Dbal/AfterCommit/AfterCommitMiddleware.php` | Concurrency | FR-CONC-001 |
| `src/Infrastructure/Dbal/AfterCommit/AfterCommitQueue.php` | Concurrency | FR-CONC-001 |
| `src/Infrastructure/Dbal/ConnectionOnlyRegistry.php` | Concurrency | FR-CONC-001 |
| `src/Infrastructure/Dbal/DbalPollStore.php` | Storage | FR-STORAGE-001 |
| `src/Infrastructure/Dbal/DbalSql.php` | Storage | FR-STORAGE-001 |
| `src/Infrastructure/Dbal/DbalWriteRunner.php` | Concurrency | FR-CONC-001 |
| `src/Infrastructure/Dbal/TableNames.php` | Storage | FR-STORAGE-001 |
| `src/Infrastructure/Doctrine/Entity/Poll.php` | Storage | FR-STORAGE-002 |
| `src/Infrastructure/Doctrine/Entity/PollBallot.php` | Storage | FR-STORAGE-002 |
| `src/Infrastructure/Doctrine/Entity/PollChoice.php` | Storage | FR-STORAGE-002 |
| `src/Infrastructure/Doctrine/Entity/PollOption.php` | Storage | FR-STORAGE-002 |
| `src/Infrastructure/Doctrine/SchemaListener.php` | Storage | FR-STORAGE-002 |
| `src/Infrastructure/Support/IdentifierVoterDirectory.php` | Queries and results | FR-QUERY-001 |
| `src/Infrastructure/Support/NullRelativeTime.php` | Bridges | FR-BRIDGE-001 |
| `src/Infrastructure/Support/PassThroughSubjectResolver.php` | Queries and results | FR-QUERY-001 |
| `src/Infrastructure/Support/Psr6TallyCache.php` | Ballots and tallies | FR-TALLY-002 |
| `src/Infrastructure/Support/PsrLogAuditSink.php` | Events and audit | FR-AUDIT-001 |
| `src/Infrastructure/Support/UuidV7IdGenerator.php` | Storage | FR-STORAGE-001 |
| `src/Infrastructure/Symfony/Command/CloseDueCommand.php` | Console | FR-CONSOLE-001 |
| `src/Infrastructure/Symfony/Command/PurgeSubjectCommand.php` | Console | FR-CONSOLE-001 |
| `src/Infrastructure/Symfony/Command/VoterForgetCommand.php` | Console | FR-CONSOLE-001 |
| `src/Infrastructure/Symfony/Controller/PollKitController.php` | Pages | FR-UI-001, FR-UI-002 |
| `src/Infrastructure/Symfony/Controller/UiOptions.php` | Pages | FR-UI-001, FR-UI-002 |
| `src/Infrastructure/Symfony/DependencyInjection/Compiler/BridgesPass.php` | Bridges | FR-BUNDLE-001, FR-BRIDGE-001, FR-TWIG-001 |
| `src/Infrastructure/Symfony/DependencyInjection/Compiler/CsrfProtectionPass.php` | Pages | FR-BUNDLE-002, FR-UI-002 |
| `src/Infrastructure/Symfony/DependencyInjection/ConfigurationTree.php` | Bundle and DI | FR-BUNDLE-001, FR-BUNDLE-002 |
| `src/Infrastructure/Symfony/DependencyInjection/Requirement.php` | Bundle and DI | FR-BUNDLE-001, FR-BUNDLE-002 |
| `src/Infrastructure/Symfony/DependencyInjection/ServiceDefinitions.php` | Bundle and DI | FR-BUNDLE-001, FR-BUNDLE-002 |
| `src/Infrastructure/Symfony/Event/PollAccessCheckEvent.php` | Access | FR-ACCESS-002 |
| `src/Infrastructure/Symfony/Event/PollKitEvents.php` | Access | FR-ACCESS-002 |
| `src/Infrastructure/Symfony/Form/BallotType.php` | Pages | FR-UI-001, FR-UI-002 |
| `src/Infrastructure/Symfony/Form/FormProfile.php` | Pages | FR-UI-001, FR-UI-002 |
| `src/Infrastructure/Symfony/Form/PollActionType.php` | Pages | FR-UI-001, FR-UI-002 |
| `src/Infrastructure/Symfony/Form/PollType.php` | Pages | FR-UI-001, FR-UI-002 |
| `src/Infrastructure/Symfony/Security/ConfigurablePollAccessChecker.php` | Access | FR-ACCESS-001 |
| `src/Infrastructure/Symfony/Security/DenyAllPollAccessChecker.php` | Access | FR-ACCESS-001 |
| `src/Infrastructure/Symfony/Security/PollKitGuard.php` | Access | FR-ACCESS-002 |
| `src/Infrastructure/Symfony/Security/PollKitVoter.php` | Access | FR-ACCESS-002 |
| `src/Infrastructure/Symfony/Security/PollPermissionSubject.php` | Access | FR-ACCESS-002 |
| `src/Infrastructure/Symfony/Security/SecurityActorResolver.php` | Access | FR-ACCESS-001, FR-ACCESS-003 |
| `src/Infrastructure/Symfony/Twig/PollComponent.php` | Twig | FR-TWIG-001 |
| `src/Infrastructure/Symfony/Twig/PollKitExtension.php` | Twig | FR-TWIG-001 |
| `src/Infrastructure/Symfony/Twig/SubjectPollsComponent.php` | Twig | FR-TWIG-001 |
| `src/Infrastructure/Symfony/Ui/DateLabels.php` | Twig | FR-TWIG-001 |
| `src/Infrastructure/Symfony/Ui/OptionLines.php` | Pages | FR-UI-001, FR-UI-002 |
| `src/Infrastructure/Symfony/Ui/PollViewBuilder.php` | Twig | FR-TWIG-001 |
| `src/NowoPollKitBundle.php` | Bundle and DI | FR-BUNDLE-001, FR-BUNDLE-002 |
| `src/Resources/config/doctrine/Poll.orm.xml` | Storage | FR-STORAGE-002 |
| `src/Resources/config/doctrine/PollBallot.orm.xml` | Storage | FR-STORAGE-002 |
| `src/Resources/config/doctrine/PollChoice.orm.xml` | Storage | FR-STORAGE-002 |
| `src/Resources/config/doctrine/PollOption.orm.xml` | Storage | FR-STORAGE-002 |
| `src/Resources/config/routes.php` | Pages | FR-UI-001, FR-UI-002 |
| `src/Resources/translations/NowoPollKitBundle.ca.yaml` | Translations | FR-I18N-001 |
| `src/Resources/translations/NowoPollKitBundle.de.yaml` | Translations | FR-I18N-001 |
| `src/Resources/translations/NowoPollKitBundle.en.yaml` | Translations | FR-I18N-001 |
| `src/Resources/translations/NowoPollKitBundle.es.yaml` | Translations | FR-I18N-001 |
| `src/Resources/translations/NowoPollKitBundle.eu.yaml` | Translations | FR-I18N-001 |
| `src/Resources/translations/NowoPollKitBundle.fr.yaml` | Translations | FR-I18N-001 |
| `src/Resources/translations/NowoPollKitBundle.gl.yaml` | Translations | FR-I18N-001 |
| `src/Resources/translations/NowoPollKitBundle.it.yaml` | Translations | FR-I18N-001 |
| `src/Resources/translations/NowoPollKitBundle.nl.yaml` | Translations | FR-I18N-001 |
| `src/Resources/translations/NowoPollKitBundle.pt.yaml` | Translations | FR-I18N-001 |
| `src/Resources/views/_card.html.twig` | Twig | FR-TWIG-001 |
| `src/Resources/views/components/Poll.html.twig` | Twig | FR-TWIG-001 |
| `src/Resources/views/components/SubjectPolls.html.twig` | Twig | FR-TWIG-001 |
| `src/Resources/views/component/poll.html.twig` | Twig | FR-TWIG-001 |
| `src/Resources/views/component/subject_polls.html.twig` | Twig | FR-TWIG-001 |
| `src/Resources/views/form.html.twig` | Pages | FR-UI-001, FR-UI-002 |
| `src/Resources/views/list.html.twig` | Pages | FR-UI-001, FR-UI-002 |
| `src/Resources/views/show.html.twig` | Pages | FR-UI-001, FR-UI-002 |

## Summary

| Spec section | Files |
| --- | ---: |
| Bundle and DI | 5 |
| Identifiers | 8 |
| Polls and options | 12 |
| Ballots and tallies | 6 |
| Queries and results | 14 |
| Operations | 1 |
| GDPR | 2 |
| Access | 13 |
| Storage | 15 |
| Concurrency | 3 |
| Events and audit | 16 |
| Errors | 10 |
| Twig | 10 |
| Pages | 12 |
| Console | 3 |
| Bridges | 4 |
| Translations | 10 |
| **Total** | **144** |

Mapped files: **144 / 144** (100%). Excluded from the inventory: `tests/`, `demo/`, `docs/` and the repository tooling.

## Coverage summary

Line coverage of `src/` from the last local run (`coverage.xml`): about **42 %** (904 of 2 135 statements). The 100 %
gate (`make test-coverage-100`) is required before the 0.1.0 tag; see [`tasks.md`](tasks.md).
