# Stricter Lint Rules

## Context & Goal
Most of the recommended quality rules are already active in `backend/`. This package adds the missing ones: strict types in every PHP file, stricter PHPStan checks and the detection of deprecated code.

## Non-Goals
- Automatic enforcement through a pre-commit hook or GitHub Actions.
- Changing the Symfony standard as the base rule set, or the existing Rector sets.
- Raising the PHPStan level.

## Acceptance Criteria
- `ddev composer lint` and `ddev composer test` pass without findings.
- All new findings are fixed in the code, without ignore comments, `ignoreErrors` or a baseline. One approved exception: the three deprecated OpenAPI attributes in `HealthController`.
- For each new rule, a deliberate violation makes the lint fail. The violation is not committed.

## Open Decisions
- **Base rule set:** `@Symfony` stays. It already contains the import, PHPDoc and cleanup rules, including `no_useless_else` and `no_useless_return`, so they are not listed again.
- **Global classes:** `global_namespace_import` is not changed. The Symfony standard writes `\RuntimeException` instead of importing it, and the existing code follows that.
- **Strict types:** `declare_strict_types` is a risky rule, because it can cause a `TypeError`. This is acceptable while the code base is small and tested.
- **Loose comparisons:** reported by `phpstan-strict-rules` instead of being rewritten by the risky fixer rules `strict_comparison` and `strict_param`, so each case is reviewed.
- **Deprecated OpenAPI attributes:** swagger-php 7 deprecates the attributes in favour of `OpenApi\Spec`, but NelmioApiDocBundle 5.14 does not support the new classes. The three findings in `HealthController` are ignored in `phpstan.dist.neon`, limited to that file and count. Pinning swagger-php 6 was rejected. PHPStan reports the exception as unmatched once it is no longer needed.
- **Enforcement:** postponed, it can become a separate package.

## Checklist
- [x] Enable `declare_strict_types` in PHP-CS-Fixer and apply it
- [x] Add `phpstan-strict-rules` and fix the finding in `tests/bootstrap.php`
- [x] Add `phpstan-deprecation-rules` and resolve the findings in `HealthController`
- [x] Extend the rule on lint exceptions in `CLAUDE.md`
- [x] Verify each new rule with a deliberate violation
