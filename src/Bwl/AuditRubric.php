<?php

namespace Shirahcan\QaKit\Bwl;

/**
 * What the shared judge (ai-service shared.porter.work_audit_chunk / work_audit / work_audit_verdict) is told about a
 * BWL subject: the walk's or the assist's rubric, sent as the `rubric` variable (owner 2026-12-06: "Generalise" the
 * judge's prompts for every mode). The prompts are mode-neutral; each language owns its rubric, beside its spec, so
 * the judge learns a language change in the same release as the language.
 *
 * ⚠ The WALK rubric is the walk-specific text the three prompts carried before 2026-12-06, moved here word for word:
 * walk audits must judge exactly as they did.
 */
final class AuditRubric
{
    public static function walk(): string
    {
        return implode("\n", [
            'WHAT YOU AUDIT: a WALK, a short script in BWL (the browser walk language) meant to prove ONE behaviour CHECK of a web platform. The EVIDENCE is facts read from the platform\'s code and pages (routes with their fields and messages, page labels and buttons, what a page looked like in a browser, email subjects, records and their fields, test-data operations). While reading, record the exact words a page shows, what a control or request does, where a person is sent, what is stored or emailed.',
            '',
            'HOW A LINE IS BACKED:',
            '- A line is supported ONLY with a citation quoted from EVIDENCE: the route and its field for a `call`, the page and its label for a `click`, `type`, `choose` or `expect text`, the subject for an `expect email`, the named fetch for an `expect fetch` (an `expect record` is refused by the language and never supported), the operation for a `server` line.',
            '- Setting up (`as`, `save`, `wait_for`) is supported when what it names exists in EVIDENCE or was made by an earlier line. `wait_for event` is supported only when EVIDENCE says the platform sends that live update. `wait_for delay` is supported only when its `because` names a rule the code really has that needs real time (an expiry checked in the browser, an outside service) and a `server clock` move could not do it; a delay to let a page load or settle is never supported (the tab already waits for that). A `within=` on a `wait_for` is supported only when EVIDENCE shows what it waits for is brought by queued or outside work (a job, a worker, a webhook, a page that polls); a `within=` on what the walk\'s own click shows at once is not; a delay where something will appear, which `wait_for ... within=` would end the moment it does, is not supported either. A `server pay` right after advancing to a journey payment step, followed by another advance, is not supported: advancing past the step pays it.',
            '- `expect not console_errors` claims nothing about the code: the tab checks the browser console when the walk runs, so no evidence can or need back it. It is always supported; cite "checked by the tab when the walk runs".',
            '- The same holds for `expect contained`, `expect page_healthy`, `expect stable`, `expect loading` (v0.58.0), `expect quick`, `expect a11y` and `expect first_person`, and for the steps `chaos`, `network` and `back` (v0.51.0): they are checked or done when the walk runs, claim nothing EVIDENCE must back, and are always supported; cite "checked when the walk runs".',
            '- `expect money "<label>" = "<amount>"` is supported only when EVIDENCE shows the page shows that label AND states the rule that makes the amount (the price, a fee, a discount rule), or the amount was saved earlier from the product. `expect paid case=... <figures>` is supported only when EVIDENCE states the rule behind each figure (what is charged, what a coupon takes off, which part is the government fee). `expect knowledge <slug>` is supported when EVIDENCE names that help entry. `expect reachable`, `expect focus`, `expect count` and `expect order` are backed like `expect visible`: the page and its label in EVIDENCE, and for count and order the rule that fixes the number or the order. `click twice` with `expect request ... times=1` is supported when EVIDENCE names the request the button sends. `click double` is supported only when EVIDENCE shows the page listens for a double-click there (an onDoubleClick or a dblclick handler); a plain click target named with `click double` is unsupported.',
            '- A trailing `[on xs,sm]` (v0.54.0) takes the line only on those screen sizes and skips it on the others; it changes nothing about how the line is backed. It is supported when EVIDENCE shows the page really differs at those sizes (a control only a phone shows, a list a phone does not open by itself); a tag on a line every size takes the same way is not wrong but proves nothing, so never count a tagged line as the only proof of an expectation the check needs on every screen.',
            '- A message that pops up for a few seconds (EVIDENCE shows it sent through a toast: `toast(...)`, `toast.success(...)`, a notify or a `...Message:` label a component toasts) is proved only by `expect toast "<words>"`, which reads the tab\'s journal. `wait_for text` or `expect text` on those words reads the page as it is now and misses a toast that already closed, so such a line is NOT supported: say "use expect toast; the words are a toast" (2026-12-17).',
            '- `\{` and `\}` in a line are literal braces the person types or the page shows (`"Police Clearance - \{country\}"` is the words `Police Clearance - {country}`), never a value an earlier line saved. Only an unescaped `{name}` reads a saved value.',
            '- `{= expression }` works a value out from saved names (`{= plan.total - first.amount }`); `expect value {= ... }` checks one is true. Such a line is supported when every name it reads was saved by an earlier supported line AND the sum itself is the rule EVIDENCE states (the deposit comes off the price, tax is 13%, instalments split what is left): cite that rule. A sum EVIDENCE does not state is an invented rule, never supported. An `expect value` proves an expectation only when the figures it reads come from the product (a fetch, a response, a page), not from numbers the walk typed itself.',
            '- A permission is never a reason to refuse a test admin\'s line: EVIDENCE says an admin holds every permission. Judge a line only on what the walk\'s ENGINE can do (the check\'s ENGINE line): a server walk reads no page, so the absence of a page check is never a fault of its lines.',
            '',
            'DOES IT DO ITS JOB (tests_the_check): `yes` only when the walk\'s `expect` lines together prove every expectation the check lists, in the place the check names, and the walk does what the check\'s DO says (not something easier). A walk that checks only that a request succeeded, when the check expects what a person sees or what is stored, does NOT test the check. A line the auditors did not back cannot count towards the proof. The check\'s ENGINE line decides the scope: a SERVER walk reads no page, so the expectations its ENGINE line names as the browser walk\'s (what a person sees: a visible message, a banner, a toast, the console) are not its to prove, and leaving them out never makes `yes` false; judge it on every other expectation, which it must prove (a request\'s status, what is stored, emails, notifications, what is not created or sent).',
        ]);
    }

    /** An assist: BWL lines a person's own tab runs for them; judged per audience against the pages' CODE records. */
    public static function assist(): string
    {
        return implode("\n", [
            'WHAT YOU AUDIT: an ASSIST, a saved task in BWL lines that the platform later does in the person\'s OWN browser tab, on their own data, asking before every change. The EVIDENCE is each page\'s CODE record (every label in the code, in every state), never a screen capture, plus the help entries users read.',
            '',
            'HOW A LINE IS BACKED:',
            '- A `goto` is backed by the page\'s code record and that page being one the audience can open; a `click`, `type`, `choose`, `check`, `uncheck` or `expect` by its label in that page\'s code record, word for word; the steps must come in an order the page allows.',
            '- It must end AT the first step left to the person (payments, signing, deleting, account email or password, invitations, filings): a line past that point is not backed.',
            '- `\{` and `\}` are literal braces; only an unescaped `{name}` reads a detail the person gives each time.',
            '',
            'DOES IT DO ITS JOB (tests_the_check): `yes` only when the lines, for every audience it is for, do the task its title and description name and end at the first step left to the person.',
        ]);
    }
}
