# Shared PHP website stack

8fold PHP website projects share this technology baseline:

- PHP 8.5+ with strict types and immutable data objects.
- Apache HTTP Server with `public/` as DocumentRoot and physical directory routing
  (per-route `index.php` controllers, not a single front controller).
- MySQL 8 with prepared statements through the database gateway.
- Server-rendered semantic HTML meeting WCAG 2.2+ AA, progressively enhanced
  with vanilla JavaScript and CSS custom properties.
- Composer for dependency management and command entry points, PHPUnit for
  automated tests, PHPStan for static analysis, and PHPCS for code style.

The repository's README describes its purpose and implementation-specific
dependencies, hosting, and setup. Dependency manifests and executable tool
configuration define exact supported versions and commands.
