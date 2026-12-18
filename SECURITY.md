# Security

Mizarel holds what a team knows, sometimes including where its systems are and how they work. Security reports are taken seriously.

## Reporting a vulnerability

Please **do not open a public issue**. Use GitHub's private reporting instead: on the repository page go to **Security → Report a vulnerability**. Only the maintainer sees the report.

Include what you found, the steps to reproduce it and the version (commit) you tested. You will get an answer within a few days; once a fix is out, the advisory is published with credit to you, unless you prefer otherwise.

## Supported versions

Only the latest version on the `main` branch receives security fixes.

## What Mizarel does to protect your data

- Personal keys for the MCP server are stored hashed and expire after a year (`MIZAREL_KEY_DAYS`); a new key revokes the old one, and deactivating a person revokes all their keys.
- Readers' agents do not even see the tools that write.
- Entries and documents are rendered with the HTML escaped and without `javascript:` links.
- Uploaded files are always downloaded as attachments, with a policy that does not let them run scripts. Only PDFs and pictures are shown inside the page, with the content type set by Mizarel from the extension (never taken from the upload, never SVG) and `nosniff`; pictures also get that policy, PDFs are left to the browser's PDF viewer.
- Pages carry a Content Security Policy: only Mizarel's own scripts run (inline ones need the nonce of the request), no plugins, forms and frames only towards Mizarel, and pictures only from Mizarel unless you list other hosts in `MIZAREL_CSP_IMG_SRC`, so a picture in an entry cannot tell another site who reads it. Pages cannot be framed by other sites.
- Login and invitations are rate limited; invitations are stored hashed, expire and work once.
- Changing the password, or setting it from an invitation, logs out every other session and "remember me" cookie of that person.
- Backups are encrypted with AES-256 when `MIZAREL_BACKUP_PASSWORD` is set; without it the backup command warns that they are not. They hold password and key hashes, so keep the bucket private either way.
- The Docker image runs as an unprivileged user (uid 10001), with the code read-only for it.
- Agents are told never to write passwords, keys or tokens into the memory, and documents mirrored from repositories are skipped when they look like they contain secrets.
