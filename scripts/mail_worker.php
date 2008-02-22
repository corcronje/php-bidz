<?php

if (PHP_SAPI !== 'cli') {
    die("This script must be run from the command line.\n");
}
require_once dirname(dirname(__FILE__)) . '/includes/bootstrap.php';
require_once dirname(dirname(__FILE__)) . '/classes/MailWorker.php';

class BidzMailSender
{
    private $from;

    public function __construct($from)
    {
        if (!is_string($from) || strpos($from, "\r") !== false || strpos($from, "\n") !== false || !filter_var($from, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Set BIDZ_MAIL_FROM to a valid sender address.');
        }
        $this->from = $from;
    }

    public function send($recipient, $subject, $body)
    {
        if (!is_string($recipient) || !filter_var($recipient, FILTER_VALIDATE_EMAIL) ||
            preg_match('/[\x00-\x1f\x7f]/', $recipient) || preg_match('/[\x00-\x1f\x7f]/', $subject)) {
            return false;
        }
        return @mail($recipient, $subject, $body, 'From: ' . $this->from .
            "\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8");
    }
}

$worker = null;
$exitCode = 0;
try {
    if ($argc !== 1 && !($argc === 3 && $argv[1] === '--retry')) {
        throw new InvalidArgumentException('Usage: php scripts/mail_worker.php [--retry QUEUE_ID]');
    }
    $hours = getenv('BIDZ_REMINDER_HOURS');
    if ($hours === false) { $hours = '24'; }
    $sender = $argc === 1 ? new BidzMailSender(getenv('BIDZ_MAIL_FROM')) : null;
    $worker = new MailWorker(Database::getConnection(), $sender, $hours);
    $worker->acquire();
    if ($argc === 3) {
        $worker->retry($argv[2]);
        echo "Failed message requeued; no mail sent.\n";
    } else {
        $worker->recover();
        $worker->schedule();
        $failures = $worker->deliver(100);
        if ($failures) {
            fwrite(STDERR, "Mail worker: delivery failures occurred; inspect mail_queue.\n");
            $exitCode = 1;
        } else {
            echo "Mail worker completed.\n";
        }
    }
    $worker->release();
} catch (Exception $exception) {
    // Do not expose connection details, SQL, addresses, or transport output.
    error_log('Bidz mail worker failed; inspect database and worker configuration.');
    fwrite(STDERR, "Mail worker failed; inspect server logs and mail_queue.\n");
    if ($worker !== null) {
        try { $worker->release(); } catch (Exception $ignored) { error_log('Bidz mail worker lock release failed.'); }
    }
    $exitCode = 1;
}
exit($exitCode);
