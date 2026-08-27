# Code sample notes

## Context

The code sample comes from the Aaria WordPress plugin. It connects a WordPress site to a hosted knowledge base service. Site administrators can synchronise content and manage documents from WordPress Admin. Visitors use a separate public chat widget.

I selected this part of the project because it shows the decisions that matter when integrating with another service. The API response format was not fully documented, the service runs behind Cloudflare, and content synchronisation can take longer than a normal request. Those details affect security, support, and the way the code is organised.

## What the code does

The PHP file in the `src` folder is the single entry point for administrative calls to the knowledge base service. It builds tenant URLs from shared settings, keeps the administrative credential on the server, applies the same timeout and transport rules to every call, and returns one predictable result shape to the rest of the plugin.

It also supports JSON requests and document uploads. When the service responds with an error, the client keeps the raw response available for debugging but returns a message that tells the site administrator what to check next.

## Why I wrote it this way

### Keep administrative credentials on the server

The public chat widget uses a low privilege client credential. Administrative operations can synchronise or remove knowledge base content, so their credential stays in PHP. The administrator talks to WordPress and WordPress talks to the service. The browser never receives the administrative credential.

### Keep HTTP behaviour in one place

Writing one remote request for each endpoint creates small differences that become expensive later. One call may have a different timeout, one may skip logging, and another may return a different error shape. The shared dispatch function gives the plugin one place to maintain headers, TLS verification, timeouts, response parsing, and logging.

### Return one predictable result

Every caller receives the same keys: success state, HTTP status, decoded data, a readable error, raw response data, and the requested URL. The admin interface does not need to guess what kind of failure it received.

### Handle an evolving API carefully

The remote service did not always return the same wrapper names for errors and lists. The client accepts the known variants in one place instead of spreading assumptions across the screens that use the data. This is a compatibility layer. When the external contract is versioned and stable, I would replace it with contract tests against the agreed response schema.

### Do not call a slow synchronisation a failure too quickly

A full synchronisation can continue on the remote service after the browser request reaches its timeout. Telling the user that it failed would encourage them to start the same operation again. The message tells them to check the current status before retrying.

### Upload through WordPress

The browser uploads the document to WordPress first. WordPress validates the file, then PHP forwards it to the remote service. Sending it directly from the browser would expose an administrative credential, so it is not an acceptable shortcut.

## What I would improve next

The existing plugin uses procedural PHP because it has no autoloader and follows the style of the surrounding codebase. With time for a focused refactor, I would put the HTTP layer behind a small interface and add contract tests for response normalisation and failure cases. That would make the boundary easier to test without changing the rest of the plugin at once.
