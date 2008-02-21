<?php

class MailWorker
{
    private $db;
    private $sender;
    private $hours;
    private $lockName;
    private $locked = false;

    public function __construct($db, $sender, $hours)
    {
        if (!is_numeric($hours) || (string)(int)$hours !== (string)$hours || (int)$hours < 1 || (int)$hours > 720) {
            throw new InvalidArgumentException('Reminder hours must be an integer from 1 to 720.');
        }
        $this->db = $db;
        $this->sender = $sender;
        $this->hours = (int)$hours;
    }

    private function query($sql, $parameters)
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($parameters);
        return $statement;
    }

    public function acquire()
    {
        $name = $this->query('SELECT DATABASE()', array())->fetchColumn();
        if (!$name) { throw new Exception('No database selected.'); }
        $this->lockName = 'bidz_mail_' . sha1($name);
        if ((int)$this->query('SELECT GET_LOCK(?, 0)', array($this->lockName))->fetchColumn() !== 1) {
            throw new Exception('Mail worker lock unavailable.');
        }
        $this->locked = true;
    }

    public function release()
    {
        if ($this->locked) {
            $released = $this->query('SELECT RELEASE_LOCK(?)', array($this->lockName))->fetchColumn();
            $this->locked = false;
            if ((int)$released !== 1) { throw new Exception('Mail worker lock was lost.'); }
        }
    }

    private function requireLock()
    {
        if (!$this->locked || (int)$this->query('SELECT IS_USED_LOCK(?) = CONNECTION_ID()', array($this->lockName))->fetchColumn() !== 1) {
            throw new Exception('Mail worker lock was lost.');
        }
    }

    public static function message($row, $type)
    {
        $title = preg_replace('/[\x00-\x1f\x7f]/', ' ', $row['title']);
        if ($type === 'live') {
            $subject = 'Auction now live: ' . $title;
            $body = 'An auction you are interested in is now live: ' . $row['title'];
        } else {
            $subject = 'Auction reminder: ' . $title;
            $body = 'An auction you are interested in starts at ' . $row['starts_at'] . ' UTC: ' . $row['title'];
        }
        return array(substr($subject, 0, 255), $body . "\n");
    }

    private function scheduleOne($row, $type)
    {
        $key = 'auction-' . $type . ':' . $row['id'];
        $valid = $row['status'] !== 'closed' && $row['role'] === 'bidder' && !$row['is_blocked'];
        if ($type === 'reminder') {
            $valid = $valid && $row['reminder_requested'] && $row['reminder_sent_at'] === null && $row['starts_at'] > $row['now_utc'];
        }
        if (!$valid) {
            $this->query("DELETE FROM mail_queue WHERE dedupe_key = ? AND status = 'pending'", array($key));
            return;
        }
        $message = self::message($row, $type);
        $available = $type === 'live' ? $row['starts_at'] : $row['remind_at'];
        $this->query("INSERT INTO mail_queue (dedupe_key, recipient, subject, body, status, available_at, created_at) VALUES (?, ?, ?, ?, 'pending', ?, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE recipient = IF(status IN ('pending','failed'), VALUES(recipient), recipient), subject = IF(status IN ('pending','failed'), VALUES(subject), subject), body = IF(status IN ('pending','failed'), VALUES(body), body), available_at = IF(status = 'pending' AND attempts > 0 AND last_error IS NOT NULL AND last_attempt_at IS NOT NULL, GREATEST(VALUES(available_at), DATE_ADD(last_attempt_at, INTERVAL LEAST(3600, 60 * POW(2, LEAST(attempts - 1, 6))) SECOND)), IF(status IN ('pending','failed'), VALUES(available_at), available_at))", array($key, $row['email'], $message[0], $message[1], $available));
    }

    public function schedule()
    {
        $this->requireLock();
        $rows = $this->query("SELECT i.id, i.reminder_requested, i.reminder_sent_at, a.title, a.status, a.starts_at, u.email, u.role, u.is_blocked, UTC_TIMESTAMP() AS now_utc, DATE_SUB(a.starts_at, INTERVAL ? HOUR) AS remind_at FROM auction_interests i JOIN auctions a ON a.id = i.auction_id JOIN users u ON u.id = i.bidder_id", array($this->hours))->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $this->scheduleOne($row, 'live');
            $this->scheduleOne($row, 'reminder');
        }
        foreach (array('live', 'reminder') as $type) {
            $this->query("DELETE q FROM mail_queue q LEFT JOIN auction_interests i ON q.dedupe_key = CONCAT(?, i.id) WHERE q.status = 'pending' AND q.dedupe_key LIKE ? AND i.id IS NULL", array('auction-' . $type . ':', 'auction-' . $type . ':%'));
        }
    }

    public function recover()
    {
        $this->requireLock();
        $this->query("UPDATE mail_queue SET status = IF(attempts >= 5, 'failed', 'pending'), available_at = UTC_TIMESTAMP(), last_error = 'Interrupted delivery; outcome unknown' WHERE status = 'sending' AND (last_attempt_at IS NULL OR last_attempt_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 HOUR))", array());
    }

    public function retry($id)
    {
        $this->requireLock();
        if (!is_string($id) || !preg_match('/^[1-9][0-9]{0,19}$/D', $id) || (strlen($id) == 20 && strcmp($id, '18446744073709551615') > 0)) {
            throw new InvalidArgumentException('Invalid queue ID.');
        }
        $statement = $this->query("UPDATE mail_queue SET status = 'pending', attempts = 0, available_at = UTC_TIMESTAMP() WHERE id = ? AND status = 'failed'", array($id));
        if ($statement->rowCount() !== 1) { throw new Exception('No failed message with that ID.'); }
    }

    private function notification($key)
    {
        if (preg_match('/^auction-(live|reminder):([1-9][0-9]*)$/iD', $key, $matches)) {
            return array(strtolower($matches[1]), $matches[2]);
        }
        return false;
    }

    private function sendOne($row)
    {
        $notification = $this->notification($row['dedupe_key']);
        $this->db->beginTransaction();
        try {
            if ($notification) {
                $interest = $this->query("SELECT i.id, i.reminder_requested, i.reminder_sent_at, a.title, a.status, a.starts_at, u.email, u.role, u.is_blocked, UTC_TIMESTAMP() AS now_utc, DATE_SUB(a.starts_at, INTERVAL ? HOUR) AS remind_at FROM auction_interests i JOIN auctions a ON a.id = i.auction_id JOIN users u ON u.id = i.bidder_id WHERE i.id = ? FOR UPDATE", array($this->hours, $notification[1]))->fetch(PDO::FETCH_ASSOC);
                $valid = $interest && $interest['status'] !== 'closed' && $interest['role'] === 'bidder' && !$interest['is_blocked'];
                if ($notification[0] === 'reminder') {
                    $valid = $valid && $interest['reminder_requested'] && $interest['reminder_sent_at'] === null && $interest['starts_at'] > $interest['now_utc'];
                }
                if (!$valid) {
                    $this->query("DELETE FROM mail_queue WHERE id = ? AND status = 'sending'", array($row['id']));
                    $this->db->commit();
                    return true;
                }
                $message = self::message($interest, $notification[0]);
                $available = $notification[0] === 'live' ? $interest['starts_at'] : $interest['remind_at'];
                $row['recipient'] = $interest['email'];
                $row['subject'] = $message[0];
                $row['body'] = $message[1];
                $this->query('UPDATE mail_queue SET recipient = ?, subject = ?, body = ?, available_at = ? WHERE id = ?', array($row['recipient'], $row['subject'], $row['body'], $available, $row['id']));
                if ($available > $interest['now_utc']) {
                    $this->query("UPDATE mail_queue SET status = 'pending', attempts = attempts - 1 WHERE id = ?", array($row['id']));
                    $this->db->commit();
                    return true;
                }
            }
            $this->requireLock();
            $success = $this->sender->send($row['recipient'], $row['subject'], $row['body']);
            if ($success === true) {
                $this->query("UPDATE mail_queue SET status = 'sent', sent_at = UTC_TIMESTAMP(), last_error = NULL WHERE id = ? AND status = 'sending'", array($row['id']));
                if ($notification && $notification[0] === 'reminder') {
                    $this->query('UPDATE auction_interests SET reminder_sent_at = UTC_TIMESTAMP() WHERE id = ?', array($notification[1]));
                }
            } else {
                $attempts = (int)$row['attempts'];
                $delay = min(3600, 60 * pow(2, min($attempts - 1, 6)));
                $this->query("UPDATE mail_queue SET status = ?, available_at = DATE_ADD(UTC_TIMESTAMP(), INTERVAL ? SECOND), last_error = ? WHERE id = ? AND status = 'sending'", array($attempts >= 5 ? 'failed' : 'pending', $delay, 'Mail transport rejected the message', $row['id']));
            }
            $this->db->commit();
            return $success === true;
        } catch (Exception $exception) {
            $this->db->rollBack();
            throw $exception;
        }
    }

    public function deliver($limit)
    {
        $this->requireLock();
        $failures = 0;
        for ($count = 0; $count < $limit; $count++) {
            $row = $this->query("SELECT * FROM mail_queue WHERE status = 'pending' AND available_at <= UTC_TIMESTAMP() ORDER BY available_at, id LIMIT 1", array())->fetch(PDO::FETCH_ASSOC);
            if (!$row) { break; }
            $claim = $this->query("UPDATE mail_queue SET status = 'sending', attempts = attempts + 1, last_attempt_at = UTC_TIMESTAMP() WHERE id = ? AND status = 'pending'", array($row['id']));
            if ($claim->rowCount() !== 1) { throw new Exception('Mail claim failed.'); }
            $row['attempts']++;
            if (!$this->sendOne($row)) { $failures++; }
        }
        return $failures;
    }
}
