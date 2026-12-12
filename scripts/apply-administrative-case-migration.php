<?php
/** Apply the administrative exception-case migration in the local CLI environment. */
require_once dirname(__DIR__) . '/includes/bootstrap.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

$pdo->exec(
    "CREATE TABLE IF NOT EXISTS administrative_cases (
      case_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
      case_reference VARCHAR(32) NOT NULL,
      title VARCHAR(160) NOT NULL,
      case_type ENUM('CUSTODY_CONFLICT','TRANSFER_DISCREPANCY','UNAUTHORIZED_ACTION','REPEATED_FAILURE','COMPLAINT','ADMIN_REQUEST','SECURITY_REQUEST','STAFF_REQUEST','OTHER') NOT NULL DEFAULT 'OTHER',
      priority ENUM('LOW','NORMAL','HIGH','CRITICAL') NOT NULL DEFAULT 'NORMAL',
      status ENUM('OPEN','ASSIGNED','EXPLANATION_REQUESTED','ESCALATED','RETURNED_FOR_CLARIFICATION','APPROVED','REJECTED','CLOSED') NOT NULL DEFAULT 'OPEN',
      reason TEXT NOT NULL,
      reporting_user_id INT NULL,
      reporting_role ENUM('staff','security','student','admin') NULL,
      assigned_admin_user_id INT NULL,
      lost_report_id INT NULL,
      found_report_id INT NULL,
      transfer_id INT UNSIGNED NULL,
      claim_id INT NULL,
      related_entity_type VARCHAR(40) NULL,
      related_entity_id INT NULL,
      resolution_remarks TEXT NULL,
      final_decision TEXT NULL,
      due_at DATETIME NULL,
      escalated_at DATETIME NULL,
      resolved_at DATETIME NULL,
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      UNIQUE KEY uq_administrative_case_reference (case_reference),
      INDEX idx_administrative_status_priority (status,priority,created_at),
      INDEX idx_administrative_assigned_status (assigned_admin_user_id,status),
      INDEX idx_administrative_lost (lost_report_id),
      INDEX idx_administrative_found (found_report_id),
      INDEX idx_administrative_transfer (transfer_id),
      INDEX idx_administrative_claim (claim_id)
    ) ENGINE=InnoDB"
);

$pdo->exec(
    "CREATE TABLE IF NOT EXISTS administrative_case_actions (
      action_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
      case_id INT UNSIGNED NOT NULL,
      actor_user_id INT NULL,
      actor_role VARCHAR(30) NOT NULL,
      action VARCHAR(40) NOT NULL,
      previous_status VARCHAR(40) NULL,
      new_status VARCHAR(40) NULL,
      old_value TEXT NULL,
      new_value TEXT NULL,
      reason VARCHAR(500) NULL,
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      INDEX idx_admin_case_actions_case (case_id,created_at)
    ) ENGINE=InnoDB"
);

echo "Administrative exception-case tables are ready.\n";
