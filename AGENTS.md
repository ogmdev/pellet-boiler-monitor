# AGENTS.md

The application lives in `suivi/`. `suivi/AGENTS.md` holds the rules for its code, tests and quality checks. Run
every command from `suivi/`.

## The boiler is read-only

`suivi` reads the logs, counters and settings of the boiler. It never changes them: do not add a request that writes
to the boiler, even to set its clock.

## Commit messages

Use Conventional Commits: `type(scope): subject`.

- Write the subject in English, in the imperative present, in lowercase, without a final period, in 72 characters
  at most.
- Write one line, without a body. The reason for the change goes in the pull request description.
- Types: `build`, `chore`, `ci`, `docs`, `feat`, `fix`, `perf`, `refactor`, `revert`, `style`, `test`.
- The scope names the domain of the change, never the branch or the issue. Reuse a scope already in the history
  (`git log --format=%s`), such as `suivi`, `clock`, `cycles` or `dhw`.

`main` stays linear: pull requests are merged fast-forward, without a merge commit.
