# Xibo integration

This adapter targets the Xibo CMS release-4.5.6 API definition stored at `docs/xibo-swagger.json`. API traffic uses only REST; the application never connects to Xibo's MySQL database.

Set `SIGNAGE_DRIVER=xibo`, `XIBO_BASE_URL` to the Xibo origin (for example `http://localhost:8081`), and provide `XIBO_CLIENT_ID` and `XIBO_CLIENT_SECRET` locally. Secrets must not be committed. `XiboClient` requests the documented OAuth client-credentials token at `/api/authorize/access_token`, caches it before its one-hour expiry, and sends API requests below `/api` with a Bearer token.

Verified API operations and payloads from the bundled Swagger:

- `GET /api/display` and `GET /api/displaygroup` list displays/groups.
- `POST /api/library` multipart upload uses the required `files` field and optional `name`; response `mediaId` is retained.
- `POST /api/layout/fullscreen` uses `id` (media ID), `type=media`, optional `resolutionId`, and `layoutDuration`.
- `POST /api/schedule` uses required `eventTypeId`, `displayOrder`, `isPriority`, `displayGroupIds[]`, `fromDt`; layout campaign, `toDt`, `dayPartId`, and `syncTimezone` are also sent.
- `DELETE /api/schedule/{eventId}` and `DELETE /api/layout/{layoutId}` withdraw owned objects; media is retained.
- `GET /api/schedule` is used by `xibo:reconcile`, which reports discrepancies only and never deletes objects.

Before a production deployment, run `php artisan xibo:reconcile` against the configured CMS. Test fixtures use Laravel `Http::fake()` and do not require access to a live Xibo instance. Physical playback requires a separately provisioned Xibo Player and is not inferred from API success.
