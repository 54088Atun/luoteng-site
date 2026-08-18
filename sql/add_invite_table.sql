-- 好友邀请通知表
CREATE TABLE IF NOT EXISTS game_mj_invites (
    id INT AUTO_INCREMENT PRIMARY KEY,
    inviter_uid INT NOT NULL,
    invitee_uid INT NOT NULL,
    room_id VARCHAR(10) NOT NULL,
    status ENUM('pending','accepted','rejected','expired') NOT NULL DEFAULT 'pending',
    reject_reason VARCHAR(100) DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at DATETIME NOT NULL,
    INDEX idx_invitee_status (invitee_uid, status),
    INDEX idx_inviter (inviter_uid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
