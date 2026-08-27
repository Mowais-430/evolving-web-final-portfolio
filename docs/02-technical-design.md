# Knowledge base chatbot technical design record

## Purpose

This document describes the WordPress side of an integration with a hosted RAG knowledge base service. It is written for the developer who maintains the feature next and for the backend team that owns the service.

Site administrators manage content from WordPress. Visitors use a public chat widget. These two groups have different permissions, so they use different credentials and different network paths.

## Architecture

Public chat works like this:

```
Visitor browser → chat widget → knowledge base service
```

The widget uses a low privilege client credential. It can only call the public chat endpoints.

Administrative work uses this path:

```
Administrator → WordPress admin AJAX → PHP client → knowledge base service
```

The administrator submits a nonce protected request to WordPress. PHP checks the user capability, adds the administrative credential, and sends the request to the knowledge base service. The browser does not receive the administrative credential.

## Configuration

The base URL, tenant ID, client credential, and administrative credential can come from WordPress settings or deployment constants. Deployment constants take precedence so production secrets can remain outside the database.

The settings screen only displays a short prefix for stored credentials. Saving the form without changing that prefix must not overwrite the real credential.

## Component responsibilities

The configuration component reads settings and saves editable values safely. The client component sends remote requests and normalises each response. The AJAX component handles administrative requests with one shared nonce and capability check. The knowledge base page has settings, sync, documents, FAQ, feedback, content gaps, and debug areas. The shortcode component registers the public widget and exposes public configuration only.

## Important decisions

### One shared AJAX guard

Every administrative action uses the same guard. It checks the nonce and the `manage_options` capability. A nonce helps confirm the source of the request. A capability check decides whether the user is allowed to perform the action. Both are required.

### The debug page came first

The backend response format was not fully documented. Before building the management screens, I added a debug page with a small allowlist of safe read only requests. It shows the response, row count, and request timing. This let me build the remaining screens against observed API behaviour rather than guesses.

The allowlist contains only read operations. It cannot start a synchronisation or delete a document.

### Content synchronisation

Full synchronisation uses a longer timeout. If it takes longer than that, the interface asks the administrator to check status rather than run the same operation again. The last completed result is stored so the page can show useful information after it reloads.

### Document upload

WordPress validates the upload error, file size, and MIME type before PHP builds a multipart request to the remote service. The initial allowlist includes PDF, DOCX, TXT, Markdown, and CSV. A filter can adjust the allowed formats or maximum size for a particular site without changing the core plugin.

### Public widget safety

Bot replies are inserted as text rather than untrusted HTML. Citation links accept only HTTP and HTTPS URLs and use `rel="noopener nofollow"`. If a chat session expires, the widget starts a fresh session and retries once. It does not retry forever.

## Error handling

Missing configuration identifies the specific setting that needs attention. A 401 or 403 response directs the administrator to check the administrative credential. A 404 response points to the base URL or tenant ID. A 429 response asks the user to wait before retrying. A server error tells the user that the remote service is unavailable. If HTML appears where JSON was expected, the message suggests checking the URL or Cloudflare rules.

The raw response remains available in a collapsed diagnostic area for the developer. The normal administrator view stays short and actionable.

## Testing checklist

1. A non administrator cannot call an administrative AJAX action.

2. The public widget configuration contains no administrative credential.

3. Status, document list, feedback, and content gap requests render correctly.

4. Valid documents upload successfully. Oversize files and invalid MIME types are rejected locally.

5. A successful empty deletion response is accepted.

6. A full sync timeout asks the user to check status before retrying.

7. A bot reply cannot inject HTML into the page.

8. The widget receives the required CORS headers in both development and production.

## Questions for the backend team

1. What is the canonical base URL and tenant identifier format?

2. What is the multipart upload field name and the maximum accepted file size?

3. Does a full synchronisation return only after it finishes, or does it return a job ID?

4. What response schema is guaranteed for lists, sync summaries, chat replies, citations, and errors?

5. Which development and production origins are allowed by CORS?

Until these details are agreed, the compatibility logic keeps the WordPress interface resilient without hiding the uncertainty from the next maintainer.
