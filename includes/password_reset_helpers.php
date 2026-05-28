<?php
/**
 * Password reset helpers for AfyaScan AI.
 */

function ensurePasswordResetSchema(mysqli $conn): bool {
    $sql = "
        CREATE TABLE IF NOT EXISTS password_reset_tokens (
            token_id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            token_hash CHAR(64) NOT NULL,
            expires_at DATETIME NOT NULL,
            used_at DATETIME DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_token_hash (token_hash),
            INDEX idx_user_id (user_id),
            CONSTRAINT fk_password_reset_user
                FOREIGN KEY (user_id) REFERENCES users(user_id)
                ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ";

    return (bool) $conn->query($sql);
}

function createPasswordResetToken(mysqli $conn, int $userId): ?string {
    if (!ensurePasswordResetSchema($conn)) {
        return null;
    }

    $token = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $token);

    $cleanup = $conn->prepare("UPDATE password_reset_tokens SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL");
    if ($cleanup) {
        $cleanup->bind_param("i", $userId);
        $cleanup->execute();
        $cleanup->close();
    }

    $stmt = $conn->prepare("
        INSERT INTO password_reset_tokens (user_id, token_hash, expires_at)
        VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 30 MINUTE))
    ");
    if (!$stmt) {
        return null;
    }

    $stmt->bind_param("is", $userId, $tokenHash);
    $success = $stmt->execute();
    $stmt->close();

    return $success ? $token : null;
}

function findValidPasswordReset(mysqli $conn, string $token): ?array {
    if (!ensurePasswordResetSchema($conn) || $token === '') {
        return null;
    }

    $tokenHash = hash('sha256', $token);
    $stmt = $conn->prepare("
        SELECT prt.token_id, prt.user_id, u.username, u.email, u.first_name, u.last_name
        FROM password_reset_tokens prt
        JOIN users u ON prt.user_id = u.user_id
        WHERE prt.token_hash = ?
          AND prt.used_at IS NULL
          AND prt.expires_at > NOW()
          AND u.is_active = 1
        LIMIT 1
    ");
    if (!$stmt) {
        return null;
    }

    $stmt->bind_param("s", $tokenHash);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc() ?: null;
    $stmt->close();

    return $row;
}

function completePasswordReset(mysqli $conn, int $tokenId, int $userId, string $password): bool {
    $passwordHash = password_hash($password, PASSWORD_DEFAULT);

    $conn->begin_transaction();
    try {
        $updateUser = $conn->prepare("UPDATE users SET password_hash = ?, updated_at = NOW() WHERE user_id = ?");
        if (!$updateUser) {
            throw new RuntimeException('Unable to prepare user password update.');
        }
        $updateUser->bind_param("si", $passwordHash, $userId);
        $updateUser->execute();
        $updateUser->close();

        $markToken = $conn->prepare("UPDATE password_reset_tokens SET used_at = NOW() WHERE token_id = ? AND user_id = ?");
        if (!$markToken) {
            throw new RuntimeException('Unable to prepare reset token update.');
        }
        $markToken->bind_param("ii", $tokenId, $userId);
        $markToken->execute();
        $markToken->close();

        $conn->commit();
        return true;
    } catch (Throwable $e) {
        $conn->rollback();
        error_log('Password reset failed: ' . $e->getMessage());
        return false;
    }
}
?>
