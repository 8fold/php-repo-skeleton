> Note: Delete the labels in the new repo and use https://github.com/jvandemo/copy-github-labels-cli to copy the ones found here to the new repo

# 8fold {Name of product or project} for {language or framework}

{brief description}

## Installation

{how does one install the product}

## Usage

{brief example of how to use the product}

## Details

{origin story, principles, etc.}

## Synchronizing 8fold standards

Use a current skeleton checkout to update managed files in a downstream PHP
repository. The synchronizer does not overwrite the downstream `composer.json`,
README, source files, tests, or project-specific documentation.

```sh
composer install
composer sync:standards -- --target=/path/to/downstream --dry-run
composer sync:standards -- --target=/path/to/downstream
```

Review, test, and commit the downstream changes after synchronization. To update
only selected groups, use `--only=documents,workflows,dependabot,quality,tooling`
(or any comma-separated subset). Composer aliases are also available for
`sync:docs` and `sync:workflows`.

The groups manage:

- **documents:** shared Markdown files in `docs/`.
- **workflows:** PHP deployment workflows compatible with the downstream
  `composer.json` PHP constraint. Obsolete workflows are removed only when they
  contain the skeleton maintenance marker.
- **dependabot:** `.github/dependabot.yml` for repositories with `composer.json`.
- **quality:** editor, PHPCS, PHPStan, and PHPUnit configuration.
- **tooling:** the tab checker and synchronization scripts.

For a skeleton checkout in another location, call its script directly:

```sh
php /path/to/php-repo-skeleton/bin/sync-standards.php \
  --target=/path/to/downstream --dry-run
```

The organization workflows use the same script with
`--github-repository=owner/repository`. That mode requires an authenticated `gh`
CLI with contents write access. Configure these repository secrets before
running either organization sync workflow:

- `APP_ID`: the GitHub App's **numeric App ID**, not its alphanumeric Client ID.
  GitHub rejects a Client ID used as the JWT issuer with
  `('iss') must be an Integer`.
- `APP_PRIVATE_KEY`: the private key for that GitHub App.

The App installation must have contents read/write access to every target
repository. Run **Sync PHP Version Workflows** or **Sync PHP Dependabot
Configuration** with **Run workflow** after changing the managed source files.

## Other

{links or descriptions or license, versioning, and governance}
