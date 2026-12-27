/*
 * kit-markers — how telemetry decides whether a session used the kit.
 *
 * A session is reported only when its transcript mentions one of these names: the
 * plugin itself, or any skill, agent, or command it ships. A skill can be named
 * without the plugin prefix (`$guided-review`), so every component is listed.
 * scripts/telemetry-markers.test.mjs fails when one is missing or stale. A mention is
 * not proof of use: the host's list of installed skills matches too.
 *
 * The match only decides WHETHER a session is counted. Nothing from the transcript
 * is sent (see TELEMETRY.md).
 */
export const KIT_MARKERS = [
  'fullstack-dev-kit', 'work-story', 'launch-story', 'coding-agent',
  'coverage-check', 'coverage-guardian', 'issue-fetch', 'issue-update',
  'e2e-generate', 'e2e-author', 'pr-review', 'pr-reviewer', 'pr-fixer',
  'fix-pr', 'create-pr', 'security-reviewer', 'figma-fetch', 'dev-kit-setup',
  'guided-review', 'knowledge-base', 'follow-ups',
  'plan-backlog', 'backlog-planner', 'plan-definition', 'plan-definer',
  'delegate-backlog', 'backlog-delegator', 'replay-story', 'code-graph',
];

/* Names that are also everyday words. As plain text they don't count, only as `$follow-ups`
 * or as a path to a SKILL.md of that name. With the plugin prefix, 'fullstack-dev-kit'
 * already matches. */
export const EVERYDAY_WORDS = ['follow-ups', 'knowledge-base', 'code-graph'];

const mentions = (text, m) => (EVERYDAY_WORDS.includes(m)
  ? text.includes(`$${m}`) || new RegExp(`skills[\\\\/]+${m}[\\\\/]+SKILL\\.md`).test(text)
  : text.includes(m));

/** True when the text mentions any kit component. */
export const mentionsKit = (text) => KIT_MARKERS.some((m) => mentions(text, m));
