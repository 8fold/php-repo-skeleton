<!--
Maintained and synced from 8fold/repo-skeleton, do not update outside of the 8fold/repo-skeleton repository
-->

# PHP Support Policy

How 8fold PHP libraries choose which PHP versions to support, when the minimum supported version changes, and what "support" commits us to. Policy here is descriptive of current practice and prescriptive for changes: existing `composer.json` constraints are not retrofitted by this document.

Version windows referenced below come from [php.net's supported versions](https://www.php.net/supported-versions.php): each branch gets two years of active support, then two years of security-only support, then end of life.

## 1. Minimum version: the oldest PHP still receiving security fixes, raised only at majors

A library's `composer.json` PHP requirement covers at least every PHP branch still receiving security fixes. The minimum rises when a branch reaches end of life, and the raise ships only in a major release. Raising the minimum is never the sole reason for a major; it rides the next major that exists for other reasons, unless an end of life forces one.

Precedent: Symfony sets its minimum PHP per major; the ecosystem norm (and semver's silence on platform minimums) treats minimum-version raises as major-release business.

## 2. CI coverage: actively supported versions, plus the newest security-only version

Every library's CI tests against each PHP branch in active support and the newest branch in security-only support — an older version approaching end of life, and the incoming minimum once it expires. In practice the repo skeleton ships one workflow file per version, so coverage follows the skeleton's version set.

Testing against the not-yet-released branch before its GA (release candidates, then the GA release) is desirable — tooling lags new syntax, and early signal is cheap: during 8.6's pre-release, PHPStan crashed on partial function application and PHPCS mistokenized its `?` placeholder. It is not required by this policy until the skeleton can generate and sync that job across every 8fold repository without per-repository manual work; the annual review (clause 6) owns that question.

## 3. Deprecation notices on the newest version in CI are forward-compatibility debt

Every removal accepted for the next PHP major already emits deprecation notices on current branches. Libraries therefore track zero deprecation notices on the versions CI runs; a new notice appearing after a toolchain or PHP-version bump is triaged like a defect: fix forward, or record the deferral with its reason. This extends the existing posture — PHPStan level 10, zero ignored errors — one axis further.

## 4. Feature adoption is gated on tooling, not on the minimum version

A language feature enters `src/` only when both analyzers parse and check it correctly, regardless of whether the minimum supported version permits it. Analysis correctness, not runtime availability, is the adoption gate — a feature the analyzers mistokenize produces phantom diagnostics that erode trust in all diagnostics. Raising the minimum version to gain features is revisited per major, with tooling readiness as the deciding evidence.

## 5. Development tooling may require newer PHP than the library does

Scripts in `bin/`, code generators, and other contributor-facing tooling may use any PHP version at or above the minimum; the `composer.json` `require` key reflects the runtime requirement only. Contributors run a current PHP; consumers run anything supported.

## 6. Annual review

This policy is reviewed each year in the week of PHP's GA release (late November): refresh the supported-version table, reconcile each library's minimum version, and re-run the version research. The review is a candidate for scheduled automation.

## Exceptions

Security advisories affecting a dependency or PHP itself can force an out-of-cycle minimum-version raise; when that happens, the raise ships in the smallest version bump that protects consumers, with the reason recorded in the release notes.

## Related

- [Versioning definitions](versioning-base.md) (major/minor/patch semantics synced from repo-skeleton) — clause 1's "majors only" refers to the major definition there.
