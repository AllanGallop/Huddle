# Privacy and GDPR

Tools for privacy compliance and member data rights.

[← Back to features](README.md)

## Privacy policy

- Public privacy policy page with configurable controller name and contact email
- New users must accept the policy before accessing the platform
- Policy version tracked per user

## Data export

Members can download their personal data as JSON from **Settings → Privacy**. That download includes the linked membership record when one exists. It does not include other members.

## Membership records

A membership can exist without an account. Deleting an account detaches that membership and keeps the membership history. Erasing the member is a separate action.

People with **Manage privacy requests** use **Organisation → Privacy** to:

- Review data quality: missing required fields, possible duplicates, unconfirmed details, and imports awaiting review.
- Record an access, rectification, erasure, restriction, objection, or other request, with the received date, verification, owner, due date, and status history. Deadlines are visible and are never approved automatically. `GDPR_REQUEST_DUE_DAYS` is the default due period, not a statutory deadline.
- Prepare a private access package. The package lists what it includes and what it does not include, must be reviewed before download, can record redactions, is not emailed, and is not described as a complete response.
- Preview retention. Rules stay disabled until an administrator enables and approves them. Each rule names its category and the event that starts the clock. The preview explains why a row is due. Holds cover open requests and other recorded reasons. A decision stores the reviewer and the justification. The queue never deletes by itself.
- Preview erasure before running it. The preview distinguishes delete, anonymise, and retain. Confirmation requires **Approve retention and erasure**. Erasure runs in a transaction, revokes sessions and tokens, deletes private export files, and keeps an audit entry that does not copy the erased data.

Audit entries do not store dates of birth, claim tokens, or export bodies. Audit access is limited to **Manage privacy requests**.

Restoring a database backup can bring back rows that were erased. After a restore, run `php artisan gdpr:apply-erasure-markers` before treating those rows as live. Rollback cannot recreate personal data that erasure has already removed.

## Cookie consent

A cookie consent banner is shown to visitors.

## Configuration

Set in `.env`:

```dotenv
GDPR_CONTROLLER_NAME="Your Organization"
GDPR_CONTACT_EMAIL=privacy@example.org
GDPR_POLICY_VERSION=1.0
GDPR_REQUEST_DUE_DAYS=30
GDPR_EXPORT_RETENTION_DAYS=30
```

`GDPR_EXPORT_RETENTION_DAYS` is how long a prepared access package is kept. It is not a retention rule for member records.

User-facing privacy controls are in [User settings](user-settings.md). Membership administration is in [Membership](membership.md).
