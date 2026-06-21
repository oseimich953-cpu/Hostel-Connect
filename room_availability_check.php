<?php
/**
 * room_availability_check.php
 * 
 * RoomAvailability Class - Handles room availability checking, 
 * booking locks, queue management, and overbooking prevention.
 * 
 * @package HostelConnect
 * @author Hostel Connect Team
 * @version 2.0
 */

if (!defined('APP_URL')) {
    require_once 'env_config.php';
}

class RoomAvailability {
    private $conn;
    private $table_prefix = '';
    
    public function __construct($conn, $prefix = '') {
        $this->conn = $conn;
        $this->table_prefix = $prefix;
        
        // Ensure all required tables exist
        $this->ensureTables();
    }
    
    /**
     * Create all required tables if they don't exist
     */
    private function ensureTables() {
        // Create receipt_uploads table
        $this->conn->query("CREATE TABLE IF NOT EXISTS {$this->table_prefix}receipt_uploads (
            id INT AUTO_INCREMENT PRIMARY KEY,
            occupant_id INT NOT NULL,
            receipt_number VARCHAR(100),
            amount DECIMAL(10,2),
            payment_method VARCHAR(50),
            file_path VARCHAR(500),
            status ENUM('pending', 'approved', 'rejected', 'completed') DEFAULT 'pending',
            admin_notes TEXT,
            uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            reviewed_at DATETIME NULL,
            reviewed_by INT NULL,
            INDEX idx_occupant (occupant_id),
            INDEX idx_status (status)
        )");
        
        // Create booking_locks table
        $this->conn->query("CREATE TABLE IF NOT EXISTS {$this->table_prefix}booking_locks (
            id INT AUTO_INCREMENT PRIMARY KEY,
            room_id INT NOT NULL,
            user_id INT NOT NULL,
            lock_token VARCHAR(100) UNIQUE,
            expires_at DATETIME,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_room_user (room_id, user_id),
            INDEX idx_expires (expires_at)
        )");
        
        // Create booking_queue table
        $this->conn->query("CREATE TABLE IF NOT EXISTS {$this->table_prefix}booking_queue (
            id INT AUTO_INCREMENT PRIMARY KEY,
            room_id INT NOT NULL,
            user_id INT NOT NULL,
            queue_position INT,
            status ENUM('waiting', 'processing', 'completed', 'cancelled') DEFAULT 'waiting',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_room (room_id),
            INDEX idx_user (user_id)
        )");
        
        // Add current_occupants column to rooms if not exists
        $check = $this->conn->query("SHOW COLUMNS FROM {$this->table_prefix}rooms LIKE 'current_occupants'");
        if ($check->num_rows == 0) {
            $this->conn->query("ALTER TABLE {$this->table_prefix}rooms ADD COLUMN current_occupants INT DEFAULT 0");
        }
        
        // Add max_capacity column to rooms if not exists
        $check = $this->conn->query("SHOW COLUMNS FROM {$this->table_prefix}rooms LIKE 'max_capacity'");
        if ($check->num_rows == 0) {
            $this->conn->query("ALTER TABLE {$this->table_prefix}rooms ADD COLUMN max_capacity INT DEFAULT NULL");
        }
        
        // Add capacity column to rooms if not exists (fallback)
        $check = $this->conn->query("SHOW COLUMNS FROM {$this->table_prefix}rooms LIKE 'capacity'");
        if ($check->num_rows == 0) {
            $this->conn->query("ALTER TABLE {$this->table_prefix}rooms ADD COLUMN capacity INT DEFAULT 1");
        }
        
        // Add booking_expires_at column to occupants if not exists (for 72‑hour expiration)
        $check = $this->conn->query("SHOW COLUMNS FROM {$this->table_prefix}occupants LIKE 'booking_expires_at'");
        if ($check->num_rows == 0) {
            $this->conn->query("ALTER TABLE {$this->table_prefix}occupants ADD COLUMN booking_expires_at DATETIME NULL");
        }
        
        // Add receipt_uploaded column to occupants if not exists
        $check = $this->conn->query("SHOW COLUMNS FROM {$this->table_prefix}occupants LIKE 'receipt_uploaded'");
        if ($check->num_rows == 0) {
            $this->conn->query("ALTER TABLE {$this->table_prefix}occupants ADD COLUMN receipt_uploaded TINYINT(1) DEFAULT 0");
        }
        
        // Add pending_bookings column to rooms if not exists
        $check = $this->conn->query("SHOW COLUMNS FROM {$this->table_prefix}rooms LIKE 'pending_bookings'");
        if ($check->num_rows == 0) {
            $this->conn->query("ALTER TABLE {$this->table_prefix}rooms ADD COLUMN pending_bookings INT DEFAULT 0");
        }
        
        // Add is_available column to rooms if not exists
        $check = $this->conn->query("SHOW COLUMNS FROM {$this->table_prefix}rooms LIKE 'is_available'");
        if ($check->num_rows == 0) {
            $this->conn->query("ALTER TABLE {$this->table_prefix}rooms ADD COLUMN is_available TINYINT(1) DEFAULT 1");
        }
        
        // Add receipt_status column to occupants if not exists
        $check = $this->conn->query("SHOW COLUMNS FROM {$this->table_prefix}occupants LIKE 'receipt_status'");
        if ($check->num_rows == 0) {
            $this->conn->query("ALTER TABLE {$this->table_prefix}occupants ADD COLUMN receipt_status VARCHAR(50) DEFAULT NULL");
        }
    }
    
    /**
     * Get available spots for a room
     * 
     * @param int $room_id
     * @return int Number of available spots
     */
    public function getAvailableSpots($room_id) {
        $result = $this->checkAvailability($room_id, 1);
        return $result['available_spots'] ?? 0;
    }
    
    /**
     * Check if room has available space
     * Counts:
     * - active occupants (already moved in)
     * - pending occupants (no receipt yet, not expired)
     * - pending receipt approvals (receipt uploaded, waiting)
     * 
     * @param int $room_id
     * @param int $requested_spots
     * @return array Availability status with details
     */
    public function checkAvailability($room_id, $requested_spots = 1) {
        $room = $this->conn->query("SELECT * FROM {$this->table_prefix}rooms WHERE id = " . (int)$room_id)->fetch_assoc();
        if (!$room) {
            return [
                'available' => false, 
                'message' => 'Room not found',
                'available_spots' => 0
            ];
        }
        
        $max_capacity = isset($room['max_capacity']) && $room['max_capacity'] > 0 
            ? $room['max_capacity'] 
            : ($room['capacity'] ?? 1);
        $current_occupants = $room['current_occupants'] ?? 0;
        
        // 1. Count pending occupants (status = 'pending' and not expired, and no receipt uploaded yet)
        $pending_occupants_stmt = $this->conn->prepare("
            SELECT COUNT(*) as count 
            FROM {$this->table_prefix}occupants 
            WHERE room_id = ? 
              AND status = 'pending' 
              AND receipt_uploaded = 0
              AND (booking_expires_at IS NULL OR booking_expires_at > NOW())
        ");
        $pending_occupants_stmt->bind_param("i", $room_id);
        $pending_occupants_stmt->execute();
        $pending_occupants = $pending_occupants_stmt->get_result()->fetch_assoc()['count'];
        $pending_occupants_stmt->close();
        
        // 2. Count pending receipt approvals (receipt uploaded, waiting, and booking not expired)
        $pending_receipts_stmt = $this->conn->prepare("
            SELECT COUNT(DISTINCT o.id) as count 
            FROM {$this->table_prefix}receipt_uploads ru
            JOIN {$this->table_prefix}occupants o ON ru.occupant_id = o.id
            WHERE o.room_id = ? 
              AND ru.status = 'pending'
              AND (o.booking_expires_at IS NULL OR o.booking_expires_at > NOW())
        ");
        $pending_receipts_stmt->bind_param("i", $room_id);
        $pending_receipts_stmt->execute();
        $pending_receipts = $pending_receipts_stmt->get_result()->fetch_assoc()['count'];
        $pending_receipts_stmt->close();
        
        // Total used spots = active + pending occupants + pending receipts
        $used_spots = $current_occupants + $pending_occupants + $pending_receipts;
        $available_spots = $max_capacity - $used_spots;
        
        if ($available_spots >= $requested_spots) {
            return [
                'available' => true,
                'available_spots' => $available_spots,
                'total_capacity' => $max_capacity,
                'current_occupants' => $current_occupants,
                'pending_occupants' => $pending_occupants,
                'pending_confirmations' => $pending_receipts,
                'occupancy_percent' => $max_capacity > 0 ? round(($used_spots / $max_capacity) * 100) : 0
            ];
        } else {
            return [
                'available' => false,
                'available_spots' => $available_spots,
                'total_capacity' => $max_capacity,
                'current_occupants' => $current_occupants,
                'pending_occupants' => $pending_occupants,
                'pending_confirmations' => $pending_receipts,
                'message' => "Room is fully booked. Only $available_spots spot(s) available."
            ];
        }
    }
    
    /**
     * ===== FIXED: Check availability for receipt approval =====
     * EXCLUDES the current occupant from the count
     * This allows a student to be approved even if other pending bookings exist
     * 
     * @param int $room_id
     * @param int $exclude_occupant_id
     * @param int $requested_spots
     * @return array Availability status with details
     */
    public function checkAvailabilityForApproval($room_id, $exclude_occupant_id, $requested_spots = 1) {
        $room = $this->conn->query("SELECT * FROM {$this->table_prefix}rooms WHERE id = " . (int)$room_id)->fetch_assoc();
        if (!$room) {
            return [
                'available' => false, 
                'message' => 'Room not found',
                'available_spots' => 0
            ];
        }
        
        $max_capacity = isset($room['max_capacity']) && $room['max_capacity'] > 0 
            ? $room['max_capacity'] 
            : ($room['capacity'] ?? 1);
        $current_occupants = $room['current_occupants'] ?? 0;
        
        // ===== FIXED: EXCLUDE the current occupant from ALL counts =====
        
        // 1. Count active occupants (EXCLUDING the one being approved if they're already counted)
        $active_occupants_stmt = $this->conn->prepare("
            SELECT COUNT(*) as count 
            FROM {$this->table_prefix}occupants 
            WHERE room_id = ? 
              AND status = 'active'
              AND id != ?
        ");
        $active_occupants_stmt->bind_param("ii", $room_id, $exclude_occupant_id);
        $active_occupants_stmt->execute();
        $active_occupants = $active_occupants_stmt->get_result()->fetch_assoc()['count'];
        $active_occupants_stmt->close();
        
        // 2. Count pending occupants (excluding the one being approved)
        $pending_occupants_stmt = $this->conn->prepare("
            SELECT COUNT(*) as count 
            FROM {$this->table_prefix}occupants 
            WHERE room_id = ? 
              AND status = 'pending' 
              AND receipt_uploaded = 0
              AND id != ?
              AND (booking_expires_at IS NULL OR booking_expires_at > NOW())
        ");
        $pending_occupants_stmt->bind_param("ii", $room_id, $exclude_occupant_id);
        $pending_occupants_stmt->execute();
        $pending_occupants = $pending_occupants_stmt->get_result()->fetch_assoc()['count'];
        $pending_occupants_stmt->close();
        
        // 3. Count pending receipt approvals (excluding any that belong to the same occupant)
        $pending_receipts_stmt = $this->conn->prepare("
            SELECT COUNT(DISTINCT o.id) as count 
            FROM {$this->table_prefix}receipt_uploads ru
            JOIN {$this->table_prefix}occupants o ON ru.occupant_id = o.id
            WHERE o.room_id = ? 
              AND ru.status = 'pending'
              AND o.id != ?
              AND (o.booking_expires_at IS NULL OR o.booking_expires_at > NOW())
        ");
        $pending_receipts_stmt->bind_param("ii", $room_id, $exclude_occupant_id);
        $pending_receipts_stmt->execute();
        $pending_receipts = $pending_receipts_stmt->get_result()->fetch_assoc()['count'];
        $pending_receipts_stmt->close();
        
        // Total used spots = active (excluding current) + other pending occupants + other pending receipts
        $used_spots = $active_occupants + $pending_occupants + $pending_receipts;
        $available_spots = $max_capacity - $used_spots;
        
        // ===== FIXED: Check if there's room for this occupant =====
        // The occupant needs 1 spot (themselves)
        if ($available_spots >= 1) {
            return [
                'available' => true,
                'available_spots' => $available_spots,
                'total_capacity' => $max_capacity,
                'current_occupants' => $current_occupants,
                'active_occupants_excluding' => $active_occupants,
                'pending_occupants' => $pending_occupants,
                'pending_confirmations' => $pending_receipts,
                'message' => "Room has space for this occupant"
            ];
        } else {
            return [
                'available' => false,
                'available_spots' => $available_spots,
                'total_capacity' => $max_capacity,
                'current_occupants' => $current_occupants,
                'active_occupants_excluding' => $active_occupants,
                'pending_occupants' => $pending_occupants,
                'pending_confirmations' => $pending_receipts,
                'message' => "Room is fully booked. Only $available_spots spot(s) available."
            ];
        }
    }
    
    /**
     * Create a booking lock to prevent double booking during payment
     * (This is a short‑term lock, independent of the 72‑hour payment deadline)
     * 
     * @param int $room_id
     * @param int $user_id
     * @param int $duration_minutes
     * @return array Lock creation result
     */
    public function createBookingLock($room_id, $user_id, $duration_minutes = 30) {
        // Ensure tables exist
        $this->ensureTables();
        
        // Clear old locks
        $this->conn->query("DELETE FROM {$this->table_prefix}booking_locks WHERE expires_at < NOW()");
        
        // Check if user already has a lock
        $existing = $this->conn->query("
            SELECT id, lock_token, expires_at 
            FROM {$this->table_prefix}booking_locks 
            WHERE room_id = " . (int)$room_id . " 
            AND user_id = " . (int)$user_id . " 
            AND expires_at > NOW()
        ");
        if ($existing && $existing->num_rows > 0) {
            $row = $existing->fetch_assoc();
            return [
                'success' => true, 
                'message' => 'Existing lock found',
                'token' => $row['lock_token'],
                'expires_at' => $row['expires_at']
            ];
        }
        
        $token = bin2hex(random_bytes(32));
        $expires = date('Y-m-d H:i:s', strtotime("+{$duration_minutes} minutes"));
        
        $stmt = $this->conn->prepare("
            INSERT INTO {$this->table_prefix}booking_locks (room_id, user_id, lock_token, expires_at) 
            VALUES (?, ?, ?, ?)
        ");
        $stmt->bind_param("iiss", $room_id, $user_id, $token, $expires);
        
        if ($stmt->execute()) {
            return [
                'success' => true, 
                'token' => $token, 
                'expires_at' => $expires
            ];
        }
        return [
            'success' => false, 
            'message' => 'Failed to create lock'
        ];
    }
    
    /**
     * Verify booking lock
     * 
     * @param int $room_id
     * @param int $user_id
     * @param string $token
     * @return bool True if lock is valid
     */
    public function verifyLock($room_id, $user_id, $token) {
        $safe_token = $this->conn->real_escape_string($token);
        $result = $this->conn->query("
            SELECT * FROM {$this->table_prefix}booking_locks 
            WHERE room_id = " . (int)$room_id . " 
            AND user_id = " . (int)$user_id . " 
            AND lock_token = '$safe_token' 
            AND expires_at > NOW()
        ");
        return $result && $result->num_rows > 0;
    }
    
    /**
     * Release booking lock
     * 
     * @param int $room_id
     * @param int $user_id
     */
    public function releaseLock($room_id, $user_id) {
        $this->conn->query("
            DELETE FROM {$this->table_prefix}booking_locks 
            WHERE room_id = " . (int)$room_id . " 
            AND user_id = " . (int)$user_id
        );
    }
    
    /**
     * Add to waiting queue when room is full
     * 
     * @param int $room_id
     * @param int $user_id
     * @return array Queue position result
     */
    public function addToQueue($room_id, $user_id) {
        $this->ensureTables();
        
        $max_position = $this->conn->query("
            SELECT MAX(queue_position) as max 
            FROM {$this->table_prefix}booking_queue 
            WHERE room_id = " . (int)$room_id . " 
            AND status = 'waiting'
        ");
        $position = ($max_position && $max_position->num_rows > 0) 
            ? ($max_position->fetch_assoc()['max'] ?? 0) + 1 
            : 1;
        
        $stmt = $this->conn->prepare("
            INSERT INTO {$this->table_prefix}booking_queue (room_id, user_id, queue_position) 
            VALUES (?, ?, ?)
        ");
        $stmt->bind_param("iii", $room_id, $user_id, $position);
        
        if ($stmt->execute()) {
            return [
                'position' => $position, 
                'message' => "Added to waiting queue. Position: $position"
            ];
        }
        return ['error' => 'Failed to add to queue'];
    }
    
    /**
     * Get queue position
     * 
     * @param int $room_id
     * @param int $user_id
     * @return int|null Queue position or null if not in queue
     */
    public function getQueuePosition($room_id, $user_id) {
        $result = $this->conn->query("
            SELECT queue_position FROM {$this->table_prefix}booking_queue 
            WHERE room_id = " . (int)$room_id . " 
            AND user_id = " . (int)$user_id . " 
            AND status = 'waiting'
        ");
        if ($result && $row = $result->fetch_assoc()) {
            return $row['queue_position'];
        }
        return null;
    }
    
    /**
     * Update current occupants count for a room
     * 
     * @param int $room_id
     * @return int Updated occupant count
     */
    public function updateOccupantCount($room_id) {
        $count_result = $this->conn->query("
            SELECT COUNT(*) as count 
            FROM {$this->table_prefix}occupants 
            WHERE room_id = " . (int)$room_id . " 
            AND status = 'active'
        ");
        if ($count_result) {
            $count = $count_result->fetch_assoc()['count'];
            $this->conn->query("
                UPDATE {$this->table_prefix}rooms 
                SET current_occupants = $count 
                WHERE id = " . (int)$room_id
            );
            return $count;
        }
        return 0;
    }
    
    /**
     * Clean up expired pending bookings (call by cron job or on page load)
     * 
     * @return int Number of bookings cleaned up
     */
    public function cleanupExpiredBookings() {
        // First, get the rooms that will be affected
        $room_ids_stmt = $this->conn->prepare("
            SELECT DISTINCT room_id 
            FROM {$this->table_prefix}occupants 
            WHERE status = 'pending' 
              AND receipt_uploaded = 0
              AND booking_expires_at IS NOT NULL 
              AND booking_expires_at < NOW()
        ");
        $room_ids_stmt->execute();
        $room_ids_result = $room_ids_stmt->get_result();
        $room_ids = [];
        while ($row = $room_ids_result->fetch_assoc()) {
            $room_ids[] = $row['room_id'];
        }
        $room_ids_stmt->close();
        
        // Update expired bookings to cancelled
        $stmt = $this->conn->prepare("
            UPDATE {$this->table_prefix}occupants 
            SET status = 'cancelled' 
            WHERE status = 'pending' 
              AND receipt_uploaded = 0
              AND booking_expires_at IS NOT NULL 
              AND booking_expires_at < NOW()
        ");
        $stmt->execute();
        $affected = $stmt->affected_rows;
        $stmt->close();
        
        // Decrement pending_bookings for affected rooms
        foreach ($room_ids as $room_id) {
            $this->conn->query("
                UPDATE {$this->table_prefix}rooms r
                SET pending_bookings = GREATEST(pending_bookings - 1, 0)
                WHERE id = $room_id
            ");
            
            // Update is_available if room now has capacity
            $this->conn->query("
                UPDATE {$this->table_prefix}rooms r
                SET is_available = CASE 
                    WHEN (SELECT COUNT(*) FROM {$this->table_prefix}occupants 
                          WHERE room_id = r.id 
                          AND status IN ('active', 'approved', 'confirmed')) < r.capacity 
                    THEN 1 
                    ELSE 0 
                END
                WHERE id = $room_id
            ");
        }
        
        return $affected;
    }
    
    /**
     * Get room occupancy status for display
     * 
     * @param int $room_id
     * @return array Room status with occupancy details
     */
    public function getRoomStatus($room_id) {
        $check = $this->checkAvailability($room_id, 1);
        
        $status = 'available';
        if (!$check['available']) {
            $status = 'full';
        } elseif ($check['available_spots'] <= 2) {
            $status = 'limited';
        }
        
        return [
            'status' => $status,
            'available_spots' => $check['available_spots'],
            'total_capacity' => $check['total_capacity'],
            'current_occupants' => $check['current_occupants'],
            'occupancy_percent' => $check['occupancy_percent'] ?? 0,
            'badge_class' => $this->getBadgeClass($status),
            'badge_text' => $this->getBadgeText($status, $check['available_spots'])
        ];
    }
    
    /**
     * Get CSS class for status badge
     * 
     * @param string $status
     * @return string
     */
    private function getBadgeClass($status) {
        switch ($status) {
            case 'available':
                return 'bg-success';
            case 'limited':
                return 'bg-warning text-dark';
            case 'full':
                return 'bg-danger';
            default:
                return 'bg-secondary';
        }
    }
    
    /**
     * Get status badge text
     * 
     * @param string $status
     * @param int $available_spots
     * @return string
     */
    private function getBadgeText($status, $available_spots) {
        switch ($status) {
            case 'available':
                return $available_spots . ' spot(s) available';
            case 'limited':
                return $available_spots . ' spot(s) left!';
            case 'full':
                return 'Fully Booked';
            default:
                return 'Unknown';
        }
    }
}
?>