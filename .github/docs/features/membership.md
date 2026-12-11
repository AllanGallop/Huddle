# Membership, renewals, and payments

A member record can exist without a Huddle account. An account can exist without a membership. Linking the two is optional and unique.

[← Back to features](README.md)

The public [member directory](members.md) shows people who already have accounts. The membership register, import, renewals, and payments are separate and are not visible to ordinary members.

## Coverage

Coverage is the member’s assignment to a membership period, read by the period’s start and end dates. Period names are labels only.

A person is **active** in the directory when their lifecycle is `current` and a period’s start and end contain today. A future period does not make them active before it starts. A current period still counts when a later period has already been paid.

Lifecycle values are `current`, `former`, `suspended`, `terminated`, and `deceased`. A payment or a future period does not override suspension, termination, death, or a renewal restriction.

Membership rates are set in Admin → Membership. The defaults are 20.00 for a new member and 10.00 for a returning member, in the configured currency. A returning member is someone who belonged to an earlier membership year. Renewing after the late-renewal date in that period’s year — 31 January unless an administrator changes it — uses the new member rate. A period still controls whether payment is required and whether self-service is open. Nothing is payable online until payment is required on that period.

## Register

People with **Manage members** use **Organisation → Members** (`/admin/members`) to search, filter, create, and edit member records. Contact details, date of birth, and emergency contacts stay on that register. They are not shown in the public directory or on profile pages.

Other permissions, assigned under [Roles](roles-and-permissions.md), split the rest of the work:

| Permission | Use |
|------------|-----|
| Manage members | Register, history, and membership documents |
| Import members | Spreadsheet import |
| Export membership data | Selected CSV download |
| Link membership accounts | Link or unlink an account, with an audit reason |
| Record membership payments | Manual payments, waivers, and payment refresh |
| Change renewal eligibility | Restrict or restore renewal |
| Manage privacy requests | GDPR dashboard |
| Approve retention and erasure | Approve a retention rule or confirm erasure |
| View financial reports | Financial report columns, alongside the Committee tag |

The member role does not receive these permissions. Admins still bypass gates.

Account deletion detaches the member. It does not delete the membership. Erasing the member is a separate GDPR action.

## Spreadsheet import

**Organisation → Import members** is not the existing CSV invitation. Import creates no accounts, invitations, roles, consent, or payments.

- Match updates on membership number only. Ambiguous matches are skipped.
- Blank cells do not clear stored values unless that option is confirmed.
- Unknown columns, including health, ethnicity, gender, and free-text notes, are ignored.
- The downloadable template is headers only.
- Exports prefix formula-like cells.
- Uploaded files are private and temporary. `membership:prune-imports` deletes expired files daily.

## Claiming an account

`/membership/claim` asks for the name, date of birth, and email held on the membership. The reply is the same whether or not a record matches. A verification message is sent only when those three details match exactly one member, that email is not shared, the member has no account yet, and `MEMBERSHIP_MAIL_ENABLED` is true. The link and code are stored as hashes, expire, and work once.

The member opens the link, chooses a password, and is signed in. Creating the account records acceptance of the current privacy policy. They then confirm their details and pay the membership rate for the current year. A successful payment marks that year as paid.

Someone who already has an account sees a notice on the dashboard when the current year is unpaid, and uses the same details and payment page. An administrator can still create a claim link by hand when the email on the record cannot be used.

Verification creates an account or links the account that is already signed in. An already linked member is told to sign in. Claiming does not skip Fortify authentication or two-factor authentication, and it does not change the account’s email. Creating the account records acceptance of the current privacy policy so the member can continue to the payment page.

## Renewal

The payment page uses the membership year whose renewal window is open. A closed year is not offered, even when today still falls inside it. The steps are stored on one renewal row per member and period: confirm details, acknowledge the current required documents, confirm the fee and any optional donation, then pay. A successful payment marks that year as paid.

Membership rules, a code of conduct, and a privacy notice are administrator-managed documents with an identifier, version, and body or URL. The optional communications preference is separate, unchecked, and not required. Assisted completion stores the acting user and how the member confirmed the declaration. The application does not record an acknowledgement with no actor.

A renewal completes only when the details are confirmed, every required document is acknowledged, any required fee is paid, and the member is eligible. A second completion for the same member and period is rejected. An administrator with **Record membership payments** can mark a member as paid for the current year from the register, or for a chosen year on the member page. The method is cash, bank transfer, or a card reader, and the amount is the rate above. Marking someone paid records the payment, keeps the history, and gives them coverage for that year. A second mark does not charge them again. A waiver is a separate manual payment and requires the same permission.

## SumUp

Hosted Checkout stays off until `SUMUP_ENABLED=true` and both `SUMUP_API_KEY` and `SUMUP_MERCHANT_CODE` are set. The application stores the checkout id, the transaction id, and the amount. It does not store card data.

The browser return URL is not trusted. The webhook `POST /webhooks/sumup` receives only an event type and a checkout id, and it is not signed. Fulfilment always re-fetches the checkout from SumUp and checks the merchant code, reference, currency, amount, and `PAID` status. The return page, the queued webhook job, `membership:reconcile-payments`, and the register’s refresh action all use that same check. An older pending response does not downgrade a paid checkout. A second successful payment is flagged for reconciliation and does not grant a second period. A payment that arrives after eligibility was removed is stored and flagged; it does not lift the restriction.

Fee and donation stay on separate payment rows. Refunds and adjustments are new rows. They do not delete history or cancel coverage on their own.

Use a SumUp test merchant and its API key before using a live merchant. Test and live keys both use `https://api.sumup.com` unless `SUMUP_API_BASE` is changed. Leave `SUMUP_ENABLED` false until that environment should take payments. Webhook fulfilment is queued, so production needs a queue worker when `QUEUE_CONNECTION=database`.

## Deploy and rollback

On an existing installation:

1. Back up the database and `storage/app/`.
2. Run `php artisan members:backfill --dry-run` and read the report. Backfill only covers users who already have a period assignment. It does not invent payments, declarations, or consent.
3. Run `php artisan migrate`. The migration links those existing assignments. If it cannot do so safely, it stops rather than guessing.
4. Leave membership mail and SumUp disabled until they are wanted.

Rolling back the schema does not recreate personal data removed by erasure. If a backup is restored, run `php artisan gdpr:apply-erasure-markers` before treating restored rows as live. See [Privacy and GDPR](privacy-and-gdpr.md).

## Configuration

Membership and SumUp settings live in `.env`. See the [development guide](../development.md#environment-variables) for the full list. Scheduler entries are `membership:reconcile-payments` every fifteen minutes and `membership:prune-imports` daily, alongside the existing community digest.
