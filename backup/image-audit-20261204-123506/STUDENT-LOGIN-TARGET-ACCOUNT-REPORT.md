# Target Student Login Account Report

## Exact target account

The screenshot account was confirmed in the live database during the previous investigation:

- Student ID: `2024-00288`
- User ID: `28`
- Student record ID: `16`
- Email: `yeyyyepp@gmail.com`
- Username: `student-2024-00288`
- Account status: `ACTIVE`
- Email: Verified
- Student ID: Verified
- Student ID verified by Security: Officer 20
- Student ID verification time: `2026-12-02 16:41:35`
- Admin registration approval: `PENDING`

## Root cause

The account is not blocked by a broken password hash. It uses the expected `$2y$10$` bcrypt format.

The prior implementation incorrectly made `registration_approval_status=APPROVED` a student sign-in requirement. The current workflow requires Campus Security Student ID verification, not a second Admin approval gate. The shared session guard repeated that obsolete check. The current sign-in workflow also requires a fresh login-code challenge after credentials and eligibility pass.

No password plaintext or password guess was used or reset.

## Password lookup

- Student ID lookup is normalized by trimming and uppercase SQL matching.
- Email lookup is normalized to lowercase.
- Password verification uses `password_verify()`.
- It never stores or compares plaintext passwords.
- Ambiguous or duplicate account matches are rejected generically.

## Correct login behavior

For this account, the account status, email verification, and Security Student ID verification satisfy the current access rules:

- Correct password: continue to eligibility checks.
- Email: already verified.
- Admin registration approval: `PENDING`, but pending/approved review is not an access prerequisite. An explicit registration rejection remains an account denial.
- Student ID: `VERIFIED`, so no Security-pending/rejection block.
- Account: `ACTIVE`; the student record must also remain `ENROLLED`.
- Each eligible sign-in sends a new `LOGIN`-purpose code to the registered Gmail address; the student session is created only after that code is verified.
- Registration email verification remains separate from the login-code challenge.

## Security verification history

Audit history confirms:

- Student ID was verified by Security officer 20.
- The verification occurred at `2026-12-02 16:41:35`.

The audit line dated `16:43:23` labeled `STUDENT_ACCOUNT_APPROVED` belongs to the earlier reversed Security-account workflow and does not change `registration_approval_status`.

## Changes made

- Trimmed Student ID/email identifiers.
- Added normalized uppercase Student ID lookup.
- Added exact one-match account lookup.
- Preserved `password_verify()` authentication.
- Removed Admin registration approval as a prerequisite from login, remembered-session, and authenticated-session gates; an explicit registration rejection still denies access.
- Centralized student access eligibility across password login, sessions, remember tokens, and legacy login-code completion.
- Required a fresh login-code challenge after eligibility checks for every student sign-in.
- Kept email verification and Security-only Student ID verification required.
- Updated student-facing status text to show only the applicable access checks.

## Tests performed

- PHP syntax passed for all modified PHP files.
- Nine eligibility-state smoke cases passed, including an ACTIVE/ENROLLED account with Admin status PENDING.
- Local login page returned HTTP 200; anonymous direct dashboard access redirected to student login.
- The target account’s previously confirmed status was ACTIVE, email verified, Student ID VERIFIED, and Admin registration approval PENDING; it was not re-read in this run.
- The account data was not modified.

## Tests not performed

- Live password match for user 28 because no real plaintext password was provided.
- Browser sign-in and dashboard session creation.
- Protected-page refresh, navigation, and logout tests.
- SMTP email delivery and registration-code submission.
- A fresh live database read; the PHP CLI lacks the PDO MySQL driver and no MySQL client was available.
