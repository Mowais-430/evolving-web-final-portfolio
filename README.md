# WordPress API Client — Code Sample

**Muhammad Awais** — WordPress / Full Stack Developer

A server-side integration client built for **Aaria**, a WordPress plugin that connects client sites to a hosted AI knowledge base service. This sample is the administrative integration layer: authentication, request handling, error normalization, and document uploads for a third-party API that was still evolving during development.

It was chosen as a work sample because it's less about "calling an API" and more about the decisions that keep an integration secure, debuggable, and maintainable once it's live on real client sites.

## Highlights

- **Credentials never reach the browser.** The public chat widget uses a low-privilege client credential; the administrative credential lives only in PHP and is never exposed to the front end.
- **One shared HTTP layer, not one-off requests per endpoint.** Every administrative call goes through a single dispatch function, so timeouts, TLS verification, logging, and error handling can't silently drift between endpoints.
- **A predictable response shape.** Every call returns the same keys (success, status, data, error, raw response, URL) so calling code never has to guess what kind of failure it received.
- **Designed for an under-documented, changing API.** The service didn't return consistent response shapes early on. Rather than scatter assumptions across the codebase, those variants are normalized in one place — with a note on what should replace it once the contract is stable.
- **Slow ≠ failed.** A full sync can outlive a request timeout on the remote service. Instead of reporting failure (and risking a duplicate run), the client tells the admin to check status before retrying.
- **Uploads are validated before they leave WordPress.** Files are checked for upload errors, size, and MIME type in WordPress before PHP forwards them — the remote service never receives an unvalidated file.

## Repository structure

| File | Description |
|---|---|
| [`src/aaria-kb-client.php`](src/aaria-kb-client.php) | The code sample — the shared client for all administrative calls to the knowledge base service (398 lines). |
| [`docs/01-code-sample-notes.md`](docs/01-code-sample-notes.md) | Why the code is structured this way, endpoint by endpoint. |
| [`docs/02-technical-design.md`](docs/02-technical-design.md) | Full design record: architecture, security model, error handling, testing checklist, and open questions for the backend team. |
| [`docs/03-project-readme.md`](docs/03-project-readme.md) | Project-level README for the Aaria plugin this sample is drawn from. |

## Architecture at a glance

```
Visitor  →  public chat widget  →  knowledge base service
             (low-privilege client credential)

Admin    →  WordPress admin (nonce + capability check)
         →  PHP client (this sample)
         →  knowledge base service
             (administrative credential — stays server-side)
```

## How to review this

1. Start with `docs/01-code-sample-notes.md` for context on the decisions below.
2. Read `src/aaria-kb-client.php` alongside it.
3. `docs/02-technical-design.md` covers the surrounding system if you want the fuller picture — including the open questions that were still outstanding with the backend team.

## Stack

PHP · WordPress Plugin API (Admin, AJAX, REST) · External REST integration behind Cloudflare

## Contact

**Muhammad Awais**
awaisjamil430@gmail.com
[LinkedIn](https://www.linkedin.com/in/awais-jamil7/)
