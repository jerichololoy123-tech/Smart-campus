# Smart Campus Workflow Documentation

Audit date: 2026-12-06 (Asia/Manila)  
This summary follows the existing application structure and local documentation. Exact status transitions must be confirmed in an authenticated test environment before production use.

## Student reporting

1. A student registers and completes the existing email verification and account/Student ID review gates.
2. An eligible student submits a lost-item report or found-item report through the Student Portal.
3. PHP validates submitted fields and files, associates the report with the authenticated student, and persists application records through PDO.
4. Students track their own reports and related claims through protected portal pages.

## Campus Security discovery and securing

1. Campus Security (Office B, represented by the `staff/` portal) records found items and relevant discovery details.
2. Security staff can record item/Student ID verification and custody-related actions through protected pages and APIs.
3. A transfer is recorded when an item is handed from Security to Office A; it should not be treated as received by Office A until that receiving step is recorded.

## Office A review and custody

1. Office A reviews reports and potential matches, then reviews claims and ownership evidence.
2. Office A custody pages and APIs track item custody and handover history.
3. A claim can advance only after the corresponding review and physical custody/handover steps are recorded.

## Claim, return, and release

1. A student submits a claim against an eligible found item with evidence where required.
2. Authorized Office A staff review the claim and update its outcome; status history and notifications are supported in the application.
3. When the claim is approved and the item is ready, the return workflow can record the student arrival, identity/item checks, and actual handover.
4. The release transaction records the final transfer to the student; the workflow should not show an item as returned before that action is committed.

## Roles and responsibilities

- **Student:** own profile, reports, evidence, claims, messages, and tracking.
- **Office A / Lost & Found:** report review, matching, claim review, custody and release operations.
- **Office B / Campus Security:** discovery intake, item securing, Student ID checks, transfer to Office A, and security custody.
- **Admin:** account/system oversight and audit visibility. Existing code and permissions keep operational claim/release responsibilities assigned to staff roles.

## Technical path

Portal pages and APIs include `includes/bootstrap.php`, which initializes environment configuration, the centralized PDO connection, shared helpers, and portal session context. Authenticated pages apply `middleware/auth.php` and role middleware. State changes are handled by APIs under `api/`; protected file endpoints deliver private images/evidence after authorization checks.

## Verification status

The local QA check verified required core tables and six referential relationships, and the local anonymous route checks verified portal-specific login redirects. This audit did not submit a report, claim, review decision, transfer, custody event, appointment, or release. Therefore this document describes the intended/code-supported workflow and does not certify every transition in production. Run an isolated test account workflow before relying on the live status display.
