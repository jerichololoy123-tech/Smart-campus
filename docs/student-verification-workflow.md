# Student verification workflow

The application keeps email verification, Campus Security identity verification, Administrator document review, and Campus Security account-access approval as separate records. Student Portal access is calculated by `student_portal_access_state()`; a status in one category does not approve another.

The existing registration rule requires one current, Administrator-verified Student ID Front or COR. A submitted Student ID Back and any COR enrollment period retain their own document/enrollment statuses. Historical Admin registration approvals are accepted only as evidence of document review when no current document record exists; they no longer grant account access.

An Admin-only Student ID document decision is retained in audit history but never counts as a Campus Security identity decision. If it overwrote the Security status, the record returns to Pending for Security review; `REQUIRES_REVIEW` is reserved for an actual identity discrepancy and must not be inferred from document review.

```mermaid
flowchart TD
    A["Student registers and verifies email"] --> B["Student submits Student ID Front or COR"]
    B --> C["Upload endpoint validates and stores document as Pending"]
    C --> D["Administrator reviews each document"]
    D -->|Rejected or resubmission requested| E["Student corrects and resubmits document"]
    E --> C
    D -->|At least one required document verified| F["Required document check complete"]
    A --> G["Campus Security reviews Student ID independently"]
    G -->|Rejected or record requires review| H["Student and Security resolve identity issue"]
    H --> G
    G -->|Verified| I["Security identity check complete"]
    F --> J{"Email, required document, and Security ID checks complete?"}
    I --> J
    J -->|No| K["Keep Student Portal restricted and show outstanding checks"]
    J -->|Yes| L["Campus Security decides account access"]
    L -->|Rejected| M["Record reason and notify student"]
    L -->|Approved| N["Calculate overall state as Verified"]
    N --> O["Student, Security, and Admin read the same database records"]
    O --> P["Allow protected Student Portal features"]
```

Changing a required document so that no verified Student ID Front or COR remains returns account access to Pending. A COR review also updates the matching `student_enrollments` record for its academic period.
