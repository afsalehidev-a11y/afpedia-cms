# AFPedia CMS

Open-source, independently deployable content management system for cultural organizations.

This repository contains AFPedia CMS. For the current Ya Fatemeh MVP, the CMS is deployed as the backend/admin system for the Ya Fatemeh public website. A central multi-tenant management platform and tenant self-registration are out of scope for this release.

## Technology baseline

- PHP 8.2+
- Laravel 12
- MySQL 8+ / MariaDB 10.6+ are the repository's current database targets; the final production database decision is pending confirmation.
- Modular Monolith
- PostgreSQL is technically supported by Laravel, but it is not configured or included in the current repository CI matrix.

## Development setup

Requires PHP 8.2+, Composer, and the PHP extensions required by Laravel and the selected database driver.

    cp .env.example .env
    composer install
    php artisan key:generate

Create an empty local database matching the selected DB connection, then run:

    php artisan migrate
    php artisan test
    php artisan serve

Do not commit .env files or real credentials. Never ship a default production password. The first administrator account must be created through the secure, documented bootstrap process provided for the release; a general-purpose browser installer is out of scope for the Ya Fatemeh MVP.

## Hosting

The project targets common PHP hosting environments, but compatibility with a specific provider must be verified. Publish the supported PHP/database/extension matrix only after testing against the actual target hosting provider.

## Product scope

See [Ya Fatemeh Azar MVP scope](docs/product/yafatemah-mvp-scope.md) for the release features, exclusions, delivery sequence, and acceptance criteria.
