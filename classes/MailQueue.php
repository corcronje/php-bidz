<?php

class MailQueue
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    public function enqueue($key, $recipient, $subject, $body, $availableAt)
    {
        if (!is_string($key) || $key === '' || strlen($key) > 190 ||
            preg_match('/^(auction-live|auction-reminder):/i', $key)) {
            throw new InvalidArgumentException('A non-reserved stable mail key is required.');
        }
        $statement = $this->db->prepare("INSERT INTO mail_queue (dedupe_key, recipient, subject, body, status, available_at, created_at) VALUES (?, ?, ?, ?, 'pending', ?, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE id = id");
        $statement->execute(array($key, $recipient, $subject, $body, $availableAt));
    }
}
