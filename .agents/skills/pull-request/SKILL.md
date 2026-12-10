---
name: pull-request
description: Use when opening or updating a pull request in this repository, before writing its description. Covers recording significant decisions in docs/DECISIONS.md and what PR text may contain.
---

# Opening a pull request

Prepare the title and description for review before opening a PR, unless the
user has explicitly authorized opening it. First check whether the branch
already has a PR, and read the diff against `trunk` to confirm it does what was
asked. Do not open a PR while a required check in `AGENTS.md` fails.

## 1. Record significant decisions

Record non-obvious trade-offs: choices between defensible alternatives where
we deliberately accept a downside. Before adding a record, name the reasonable
alternatives, why one won, and what it costs us. If you cannot do that from the
evidence, skip it. Do not invent a rejected alternative to justify a record.

Good engineering policies, correctness fixes, standard security practice,
refactors, and implementation explanations do not earn records by themselves.
An unsafe or broken alternative is not a genuine trade-off. Keep one record
per choice, consolidating related PRs; do not aim for a record count or one
record per PR. Offer to record a qualifying choice when preparing its PR.

A record is a section of `docs/DECISIONS.md`, added in the same PR as the code
it describes:

- **Heading:** `## YYYY-MM-DD: <the choice, in plain words>`, dated the day the
  decision was made. Keep records in date order.
- **Length:** aim for 100–150 words; maximum 200 words excluding the heading.
  Use at most three short paragraphs, no other headings:
  1. **Context:** the problem and the constraints that forced a choice.
  2. **Decision:** what was chosen. Include one code reference only if it helps
     a reader locate the rule.
  3. **Alternatives and trade-offs:** what lost and why, and what this choice
     costs or leaves open.
- **Monitored:** a choice to leave a known gap as is adds `(monitored)` to its
  heading and says in its last paragraph what would make us revisit it.
- **Reversals:** a later decision that changes a merged record gets its own
  record and links back. Don't rewrite an old record. A choice reversed before
  any record existed is one record that names the tried alternative.
- **Links:** where code or docs follow a record and a reader would ask why,
  cite the record by its heading, such as "See 'Gone posts get the page's
  response' in `docs/DECISIONS.md`." Keep these links out of
  `docs/PLUGIN-GUIDE.md` and `docs/SITE-SETUP.md`, which the customer site
  publishes without this file.

When the file grows too long to scan, move each record to its own file,
`docs/decisions/YYYY-MM-DD-<slug>.md`, and update this skill and the links.

Write the heading and record for readers outside the PR. Take inspiration from
the plain-language principles of
[ASD-STE100 Simplified Technical English](https://www.asd-ste100.org/):
short sentences, one topic per sentence, active voice, and consistent terms.
Aim for at most 25 words per sentence. Keep complete sentences. Preserve proper
names, API identifiers, and precise technical terms when needed for accuracy;
do not replace them with simpler but less accurate wording. This standard is
inspiration, not a requirement for full STE compliance or its controlled
dictionary.

Keep only the context needed to understand the choice, the strongest plausible
alternative, and the accepted downside. Include another alternative only if
it explains a separate constraint. Cut incident chronology, implementation
inventories, repeated rationale, and speculative follow-ups. Link to code or
the PR for supporting detail. Before saving, check that the reader can identify
the choice, its reason, and its cost; then remove anything that repeats them.

Use this shape, without the bracketed prompts:

```markdown
## YYYY-MM-DD: [The choice, in plain words]

[Problem and decisive constraint.]

We chose [approach] because [reason].

[Plausible alternative] would [benefit], but [reason it lost].
We accept [concrete downside].
```

## 2. Write the title and description

Follow `.github/pull_request_template.md`. Describe only changes between the
branch and `trunk`, and replace the template's guidance with specific content.

- **Title:** say why the change matters, not which function moved.
- **Description:** open with the problem in the user's terms, then the fix in
  a sentence or two. For a bug fix, give the previous and new behavior. Name
  deliberate choices too small for a record, so reviewers don't re-raise them,
  and link the record when there is one.
- **Testing:** the relevant automated commands a reviewer can run. When you
  delete tests, say what still holds each behavior.
- **Manual testing:** reproducible steps with expected results. Remove a
  section when it does not apply.
- **Screenshots:** include them for visual changes when they help review. Omit
  a screenshots section for changes without visuals.
- **Keep it public-safe:** no Linear references, credentials, private site
  details, internal infrastructure, or customer details, and no AI or
  Co-Authored-By attribution. Check quoted text and attachments too.

## 3. After review

Answer review findings in one comment grouped as **Fixed** (with the commit),
**Not fixed** (with the reason), and **Validation**. Fold any newly settled
choice into the description, and into a record when it qualifies, so the
description stays the source of truth.
