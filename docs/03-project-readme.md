# Aaria AI assistant for WordPress discussion forums

## What it does

Aaria is a custom WordPress plugin for AI assisted forum activity, knowledge base chat, analytics, Instagram workflows, subscriptions, and centrally managed scheduled work for client sites.

## Requirements

1. WordPress version 6.2 or newer.

2. PHP version 7.4 or newer.

3. A supported forum integration when forum features are enabled.

4. Valid credentials for the external services used on the site.

## Installation

1. Place the Aaria directory in the WordPress plugins directory.

2. Activate it from WordPress Admin.

3. Open the plugin settings and configure the services needed by the site.

4. For a managed client site, add the central scheduling credentials.

5. Run the health check and inspect the scheduling log before enabling automation.

## Configuration

Values can come from WordPress settings or deployment constants. Secrets belong in WordPress configuration or the deployment environment, not in the repository. If a required credential is missing, the related feature stops with a clear message. It does not use a hidden default credential.

## Architecture

The WordPress plugin provides the admin interface, REST endpoints, shortcodes, validation, and data stored on the individual site. The central hub maintains client registrations, scheduling, credential provisioning, and audit logs. External services provide AI, knowledge base, billing, Instagram, and object storage capabilities.

## Scheduled work

The WordPress cron system depends on site traffic. That is not reliable enough for time sensitive automation on a quiet client site. The central hub maintains the schedule and calls an authenticated endpoint on each client site. Before billable work runs, the endpoint checks rate limits, a shared secret, client identity, and subscription status.

Each trigger result is recorded so support can tell the difference between a configuration problem and a delayed job.

## Security defaults

1. Administrative AJAX actions check both a nonce and the required capability.

2. Secret values are compared with `hash_equals()`.

3. Scheduling actions reject requests when identity or subscription data is missing.

4. Administrative API credentials remain in PHP. Browser widgets receive only their low privilege public credentials.

5. Uploads are checked for upload errors, size, and MIME type before they are forwarded to an external service.

6. User facing responses are escaped or inserted as text rather than treated as trusted HTML.

## Troubleshooting

If automation is delayed, inspect the central scheduling log and the client trigger log. If a trigger returns 403, confirm the secret, registered email, and subscription status. If knowledge base actions return 401 or 403, check that the administrative credential is configured instead of the public client credential. If the service returns HTML, check the base URL and Cloudflare rules. If a full sync reaches its timeout, wait and check status before retrying. If the widget reports a CORS error, add the site origin and required headers to the API policy.

## Extending the plugin

Add an external API operation through the shared client rather than creating a remote request directly in an admin page. This keeps credentials, timeouts, response handling, and diagnostics consistent. Administrative actions should reuse the shared AJAX guard. Limits and allowlists should use filters so a site can adjust them without copying the plugin.
