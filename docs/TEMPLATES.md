# Templates

Pages of PollKitBundle on the UiKit page contract (REQ-UI-003). `PollKitController` builds the UiKit view models
(`Nowo\UiKitBundle\View\*`) and renders the bundle templates; `PollViewBuilder` builds the poll card shared by the
poll page and the Twig functions / components. Every bundle page extends a UiKit scaffold and fills data blocks only.
Contract test: `tests/Integration/Contract/PageContractTest.php` (UiKit `PageContractTestCase`). Twig namespace:
`@NowoPollKitBundle` (views in `src/Resources/views/`).

## Table of contents

- [Pages](#pages)
- [Unique pages](#unique-pages)
- [Fragments](#fragments)
- [Overriding templates (REQ-TWIG-001)](#overriding-templates-req-twig-001)
- [The contract](#the-contract)
- [Allowed exceptions](#allowed-exceptions)

## Pages

Every view model passes `bundle: 'NowoPollKitBundle'` (theme exception `nowo_ui_kit.theme.bundles.NowoPollKitBundle`)
and `layout: ui.layout` (null = the UiKit admin layout). Labels are `NowoPollKitBundle` translation keys. Routes are in
[INSTALLATION.md](INSTALLATION.md#routes-of-the-pages).

| Page (route) | Template | Scaffold | View model | Data blocks filled |
| --- | --- | --- | --- | --- |
| Subject polls (`nowo_poll_kit_list`) | `list.html.twig` | `page/list` | `ListPage` (header `poll_kit.ui.list.title` + subject label, action New poll when `Create` is granted, crumb to the subject; columns question, status, closes at (priority 2), voted (priority 2); row action View; `EmptyState` `poll_kit.ui.list.empty_title`; `data-testid="poll-kit-list"`); `next` = URL of the older polls or null | `nowo_ui_list_row` (cells; status on the `badge_<tone>` slots), `nowo_ui_list_after` (the "older" link, `btn_secondary` slot) |
| New poll (`nowo_poll_kit_create`) | `form.html.twig` | `page/form` | `FormPage` (header `poll_kit.ui.create.title`; `PollType` (FormKit profile `poll_kit`); submit `poll_kit.action.create`, cancel = the list; `data-testid="poll-kit-create-page"`) | none (the scaffold renders the form) |
| Edit poll (`nowo_poll_kit_edit`) | `form.html.twig` | `page/form` | `FormPage` (header `poll_kit.ui.edit.title`; `PollType` with `edit` (hidden `version`) and `locked` after the first ballot; submit `poll_kit.action.save`, cancel = the poll; `data-testid="poll-kit-edit-page"`, `data-locked`) | none |
| Poll (`nowo_poll_kit_show`) | `show.html.twig` | `page/show` | `ShowPage` (header = the question, status badge, crumb to the list; `data-testid="poll-kit-show"`, `data-status`); `card` = `PollViewBuilder::card()` | `nowo_ui_show_sections` (includes `_card.html.twig`) |
| Confirm an action (`nowo_poll_kit_action`, GET) | `@NowoUiKitBundle/page/confirm.html.twig` | `page/confirm` | `ConfirmPage` (title `poll_kit.confirm.<action>_title`, message `poll_kit.confirm.<action>`; the POST button is an `Action` with the CSRF + `version` action form; back link = `return_to` or the poll; `data-testid="poll-kit-confirm"`) | — (UiKit template, no bundle copy) |

The vote (`nowo_poll_kit_vote`) and the action POSTs render nothing: they redirect (303).

## Unique pages

None: every page extends a UiKit scaffold.

## Fragments

Not pages (no layout); rendered inside a host page or a bundle page:

| Template | Used by | Variables |
| --- | --- | --- |
| `_card.html.twig` | The poll page and both components | `poll` (array of `PollViewBuilder::card()`), `ballot_form` (`FormView` or null), `actions` (list of `View\Action`), `on_page` |
| `component/poll.html.twig` | `nowo_poll_kit_poll()` | as `_card.html.twig` |
| `component/subject_polls.html.twig` | `nowo_poll_kit_subject_polls()` | `subject`, `label`, `cards`, `list_url`, `create_url`, `more` |
| `components/Poll.html.twig`, `components/SubjectPolls.html.twig` | `<twig:NowoPollKit:Poll>`, `<twig:NowoPollKit:SubjectPolls>` | the component props (wrap the functions) |

The card paints through UiKit theme slots only (`card`, `card_header`, `card_title`, `card_body`, `card_footer`,
`badge_<tone>`, `muted`, `form_actions`, `btn_primary`, `toolbar`) and the UiKit `progress` and `action` partials;
its own classes are `nowo-poll-kit-*`.

## Overriding templates (REQ-TWIG-001)

Any bundle template can be replaced by a file at `templates/bundles/NowoPollKitBundle/<subpath>` (same relative path
as under `src/Resources/views/`). The bundle prepends that directory to the `@NowoPollKitBundle` namespace, so **an
application file at the override path always wins**; `@!NowoPollKitBundle/<subpath>` still reaches the bundle copy.

**Freeze rule.** An overridden file does not pick up vendor changes until you remove or merge it. Upgrade-safe
customisation, in this order:

| Depth | How | On a PollKit upgrade |
| --- | --- | --- |
| Preferred — no Twig fork | `nowo_poll_kit.ui.layout`, `nowo_ui_kit.layouts.admin`, `nowo_ui_kit.theme` (slots, `theme.bundles.NowoPollKitBundle`), translations, CSS on `nowo-ui-*` / `nowo-poll-kit-*` | Vendor templates and fixes apply automatically |
| Surgical | A thin `{% extends '@!NowoPollKitBundle/list.html.twig' %}` overriding one data block (`nowo_ui_list_row`, `nowo_ui_list_after`, `nowo_ui_show_sections`), or `_card.html.twig` alone | Only that block / file is frozen |
| Full-file override | Copy a page into `templates/bundles/NowoPollKitBundle/<subpath>` | That `<subpath>` is frozen until removed or merged |

Keep the `data-testid` attributes and the hidden fields of the forms (`_token`, `version`): the bundle's tests, the
demo e2e and the stale-page check (POLL_004) rely on them. The confirmation page is UiKit's; override it through
UiKit (`templates/bundles/NowoUiKitBundle/page/confirm.html.twig`) if needed.

## The contract

`PageContractTest` boots a test kernel with the pages on, renders every page over HTTP as a manager, a voter and a
member (subject polls with and without older polls and empty, create with and without errors, edit before and after
the first ballot, the poll page open / draft / closed / results hidden, the confirmation page of withdraw, open,
close, reopen, reset and delete) and replays the exact context the controller passed to Twig in UiKit's stub host.
Each page must:

1. extend a UiKit scaffold (no unique page);
2. fill the canonical blocks of the stub layout (`nowo_ui_document_title`, `nowo_ui_content`, …);
3. emit no `<html>` / `<body>`, CDN asset, inline `on*=` handler, `confirm(` or `javascript:` URL;
4. paint framework classes only through theme slots (`none`, `bootstrap5`, `tailwind`);
5. reflect the stub theme (marker class and attribute, page header through the partial);
6. print no raw or missing translation (strict rule: every message the translator could not find fails);
7. keep the hidden fields of every action form exactly once (CSRF token and poll version);
8. order the form actions as configured (`primary_first` by default; confirmation rows Cancel first).

## Allowed exceptions

None: no extra framework classes, no ignored missing translations.
