# Application module — MVP data model

This document describes the first application-catalog slice for the Ya Fatemeh MVP. It deliberately reuses the existing generic content and media modules rather than duplicating their responsibilities.

## Ownership and relationships

- `contents` is the canonical content identity. It owns the author and content type.
- `content_translations` owns the localized page title, slug, short text (`excerpt`), main body, publication status/date, and SEO fields.
- `applications` extends a content record with application-specific, non-localized metadata. Its `content_id` is unique, so one content record can have at most one application profile.
- `application_translations` stores locale-specific application description, prayer text, privacy policy, and technical information.
- `application_downloads` stores external store/direct-download links, platform, label, active state, and display order.
- `content_media` associates reusable media records with content using a role and position. Application icons, screenshots, PDF files, and attached audio can be represented as media roles without duplicating media metadata.

## Application page field mapping

| Website field | Data source |
|---|---|
| Page title | `content_translations.title` |
| Author | `contents.author_id` → users |
| View count | `applications.view_count` |
| Publication date/status | `content_translations.published_at/status` |
| Category | To be delivered by the shared category module |
| Short text | `content_translations.excerpt` |
| Main application description | `application_translations.description` |
| Screenshots and icon | `content_media` roles |
| Prayer PDF / audio files | `content_media` roles |
| Prayer text | `application_translations.prayer_text` |
| Translation tabs | One `application_translations` row per locale (fa, ur, en) |
| Store/direct download buttons | `application_downloads` |
| Version / package / platforms | `applications` |
| Installation count / total votes / aggregate rating | `applications` nullable aggregate fields |

## Deliberate non-goals in this slice

- Store rating synchronization, verified install analytics, and automatic third-party review ingestion.
- User-facing review, FAQ, update-history, and issue-report workflows. These require their own moderation, validation, and publication decisions and should be added as separate slices when their frontend/API acceptance criteria are implemented.
- Application API controllers and admin UI. The current commit adds the persistence model and relationships only; it does not claim end-to-end feature completion.

## Integrity rules to enforce in application services

- Only content with type `application` may be linked to an application profile.
- Only published content translations are returned by public application endpoints.
- Aggregate rating must be between 0 and 5; vote/install/view counts must not be negative.
- Locale codes must be normalized and unique per application.
- Download URLs must be validated and limited to allowed schemes (HTTPS for external stores; HTTPS or an explicitly approved local path for direct downloads).
- Media upload type, size, and role validation must be enforced by the media service, not by trusting client-provided MIME metadata.
