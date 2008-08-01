<?php
require_once dirname(__FILE__) . '/Money.php';
require_once dirname(__FILE__) . '/AuctionWorkflow.php';

class Bidding
{
    private $db;
    private $auctionId = null;

    public function __construct($db) { $this->db = $db; }

    private function query($sql, $values)
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($values);
        return $statement;
    }

    public function auctions()
    {
        return $this->query('SELECT id, title FROM auctions ORDER BY title, id', array())->fetchAll(PDO::FETCH_ASSOC);
    }

    public function selectAuction($id)
    {
        if ($id === null || $id === '') {
            $this->auctionId = null;
            return;
        }
        if (!is_string($id) || !AuctionWorkflow::positiveId($id) ||
            !$this->query('SELECT id FROM auctions WHERE id = ?', array($id))->fetch(PDO::FETCH_ASSOC)) {
            throw new InvalidArgumentException('Invalid auction selection.');
        }
        $this->auctionId = $id;
    }

    public static function nextMinimum($opening, $increment, $highest)
    {
        if ($highest === null) {
            return BidzMoney::compareCents($opening, '0') === 0 ? '1' : $opening;
        }
        try {
            return BidzMoney::addCents($highest, $increment);
        } catch (InvalidArgumentException $exception) {
            return null;
        }
    }

    public static function belowReserve($reserve, $amount)
    {
        return $reserve !== null && BidzMoney::compareCents($amount, $reserve) < 0;
    }

    private function lockItem($itemId)
    {
        $reference = $this->query('SELECT auction_id FROM auction_items WHERE id = ?', array($itemId))->fetch(PDO::FETCH_ASSOC);
        if (!$reference) { throw new InvalidArgumentException('Item not found.'); }
        // Lock the auction first so item operations acquire these rows in the same order.
        $auction = $this->query('SELECT id, status, starts_at, UTC_TIMESTAMP() AS now_utc FROM auctions WHERE id = ? FOR UPDATE', array($reference['auction_id']))->fetch(PDO::FETCH_ASSOC);
        $item = $this->query('SELECT * FROM auction_items WHERE id = ? AND auction_id = ? FOR UPDATE', array($itemId, $reference['auction_id']))->fetch(PDO::FETCH_ASSOC);
        if (!$auction || !$item) { throw new InvalidArgumentException('Item not found.'); }
        return array($auction, $item);
    }

    private function lockUser($id, $role)
    {
        $user = $this->query('SELECT id, role, is_blocked, email FROM users WHERE id = ? FOR UPDATE', array($id))->fetch(PDO::FETCH_ASSOC);
        if (!$user || $user['role'] !== $role || (string)$user['is_blocked'] !== '0') {
            throw new InvalidArgumentException('Your account is not permitted to perform this action.');
        }
        return $user;
    }

    private function highest($itemId)
    {
        return $this->query('SELECT id, bidder_id, amount_cents, placed_at FROM bids WHERE auction_item_id = ? ORDER BY amount_cents DESC, id ASC LIMIT 1 FOR UPDATE', array($itemId))->fetch(PDO::FETCH_ASSOC);
    }

    public function place($itemId, $bidderId, $amount)
    {
        $amount = BidzMoney::parseZar($amount);
        if ($amount === '0') {
            throw new InvalidArgumentException('A bid must be greater than zero.');
        }
        $this->db->beginTransaction();
        try {
            $locked = $this->lockItem($itemId);
            $auction = $locked[0]; $item = $locked[1];
            $this->lockUser($bidderId, 'bidder');
            if ($auction['status'] === 'closed' || $auction['starts_at'] > $auction['now_utc'] || $item['status'] !== 'active') {
                throw new InvalidArgumentException('Bidding is not open for this item.');
            }
            $highest = $this->highest($itemId);
            $minimum = self::nextMinimum($item['minimum_opening_cents'], $item['minimum_increment_cents'], $highest ? $highest['amount_cents'] : null);
            if ($minimum === null) {
                throw new InvalidArgumentException('No higher bid can be stored for this item.');
            }
            if (BidzMoney::compareCents($amount, $minimum) < 0) {
                throw new InvalidArgumentException('The minimum bid is ' . BidzMoney::formatZar($minimum) . '.');
            }
            $this->query('INSERT INTO bids (auction_item_id, bidder_id, amount_cents, placed_at) VALUES (?, ?, ?, UTC_TIMESTAMP())', array($itemId, $bidderId, $amount));
            $this->db->commit();
        } catch (Exception $exception) {
            $this->db->rollBack();
            throw $exception;
        }
    }

    public function openPending($itemId, $adminId)
    {
        $this->db->beginTransaction();
        try {
            $locked = $this->lockItem($itemId);
            $this->lockUser($adminId, 'admin');
            if ($locked[1]['status'] !== 'pending') {
                throw new InvalidArgumentException('Only a pending item can be opened.');
            }
            $this->query("UPDATE auction_items SET status = 'active' WHERE id = ?", array($itemId));
            $this->db->commit();
        } catch (Exception $exception) {
            $this->db->rollBack();
            throw $exception;
        }
    }

    public function withdraw($itemId, $adminId)
    {
        $this->db->beginTransaction();
        try {
            $locked = $this->lockItem($itemId);
            $this->lockUser($adminId, 'admin');
            if ($locked[0]['status'] === 'closed') {
                throw new InvalidArgumentException('Use Mark unsold for items in a closed auction.');
            }
            if ($locked[1]['status'] !== 'pending' && $locked[1]['status'] !== 'active') {
                throw new InvalidArgumentException('Only a pending or active item can be withdrawn.');
            }
            $this->query("UPDATE auction_items SET status = 'withdrawn' WHERE id = ?", array($itemId));
            $this->db->commit();
        } catch (Exception $exception) {
            $this->db->rollBack();
            throw $exception;
        }
    }

    public function markUnsold($itemId, $adminId)
    {
        $this->db->beginTransaction();
        try {
            $locked = $this->lockItem($itemId);
            $this->lockUser($adminId, 'admin');
            if ($locked[0]['status'] !== 'closed') {
                throw new InvalidArgumentException('Close the auction before marking an item unsold.');
            }
            if ($locked[1]['status'] !== 'pending' && $locked[1]['status'] !== 'active') {
                throw new InvalidArgumentException('Only a pending or active item can be marked unsold.');
            }
            $this->query("UPDATE auction_items SET status = 'unsold' WHERE id = ?", array($itemId));
            $this->db->commit();
        } catch (Exception $exception) {
            $this->db->rollBack();
            throw $exception;
        }
    }

    public function accept($itemId, $bidId, $adminId, $confirmWaiver, $confirmedReserve)
    {
        $this->db->beginTransaction();
        try {
            $locked = $this->lockItem($itemId);
            $item = $locked[1];
            $this->lockUser($adminId, 'admin');
            if ($item['status'] !== 'active' && $item['status'] !== 'unsold') {
                throw new InvalidArgumentException('This item cannot be accepted for sale.');
            }
            $highest = $this->highest($itemId);
            if (!$highest || (string)$highest['id'] !== (string)$bidId) {
                throw new InvalidArgumentException('The highest bid has changed or no longer exists. Review it again.');
            }
            $waived = self::belowReserve($item['reserve_cents'], $highest['amount_cents']);
            if ($confirmWaiver && (!$waived || $item['reserve_cents'] === null ||
                (string)$item['reserve_cents'] !== (string)$confirmedReserve)) {
                throw new InvalidArgumentException('The reserve has changed. Review the sale again.');
            }
            if ($waived && !$confirmWaiver) {
                $this->db->rollBack();
                return false;
            }
            $winner = $this->query('SELECT email FROM users WHERE id = ? FOR UPDATE', array($highest['bidder_id']))->fetch(PDO::FETCH_ASSOC);
            if (!$winner) { throw new InvalidArgumentException('The winning bidder no longer exists.'); }
            $this->query("UPDATE auction_items SET status = 'sold', accepted_bid_id = ?, accepted_at = UTC_TIMESTAMP(), accepted_by_admin_id = ?, reserve_waived = ? WHERE id = ?", array($bidId, $adminId, $waived ? 1 : 0, $itemId));
            $this->query("INSERT INTO mail_queue (dedupe_key, recipient, subject, body, status, available_at, created_at) VALUES (?, ?, ?, ?, 'pending', UTC_TIMESTAMP(), UTC_TIMESTAMP())", array('sale-item-' . $itemId, $winner['email'], 'Your bid was accepted', 'Your bid of ' . BidzMoney::formatZar($highest['amount_cents']) . ' for auction item #' . $itemId . ' has been accepted.'));
            $this->db->commit();
            return true;
        } catch (Exception $exception) {
            $this->db->rollBack();
            throw $exception;
        }
    }

    public static function itemStatuses()
    {
        return array('pending', 'active', 'sold', 'unsold', 'withdrawn');
    }

    public static function validItemStatus($status)
    {
        return is_string($status) && ($status === '' || in_array($status, self::itemStatuses(), true));
    }

    /**
     * Return the highest bid per item, optionally scoped to an auction and status.
     */
    public function items($status = '')
    {
        if (!self::validItemStatus($status)) {
            throw new InvalidArgumentException('Invalid item status selection.');
        }
        $sql = 'SELECT ai.id, ai.equipment_item_id, ai.status, ai.reserve_cents, ai.accepted_bid_id, ai.accepted_at, ai.reserve_waived, a.title AS auction_title, a.status AS auction_status, l.lot_number, e.title AS item_title, b.id AS bid_id, b.amount_cents, b.bidder_id, u.first_name, u.last_name FROM auction_items ai JOIN auctions a ON a.id = ai.auction_id JOIN lots l ON l.id = ai.lot_id JOIN equipment_items e ON e.id = ai.equipment_item_id LEFT JOIN bids b ON b.id = (SELECT b2.id FROM bids b2 WHERE b2.auction_item_id = ai.id ORDER BY b2.amount_cents DESC, b2.id ASC LIMIT 1) LEFT JOIN users u ON u.id = b.bidder_id';
        $parameters = array();
        $conditions = array();
        if ($this->auctionId !== null) {
            $conditions[] = 'ai.auction_id = ?';
            $parameters[] = $this->auctionId;
        }
        if ($status !== '') {
            $conditions[] = 'ai.status = ?';
            $parameters[] = $status;
        }
        if (count($conditions)) {
            $sql .= ' WHERE ' . implode(' AND ', $conditions);
        }
        return $this->query($sql . ' ORDER BY a.starts_at DESC, ai.id', $parameters)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function history($itemId, $search = '')
    {
        $sql = 'SELECT b.id, b.amount_cents, b.placed_at, u.id AS bidder_id, u.first_name, u.last_name, u.email FROM bids b JOIN users u ON u.id = b.bidder_id WHERE b.auction_item_id = ?';
        $parameters = array($itemId);
        if ($search !== '') {
            $pattern = '%' . str_replace(array('=', '%', '_'), array('==', '=%', '=_'), $search) . '%';
            $sql .= " AND (u.first_name LIKE ? ESCAPE '=' OR u.last_name LIKE ? ESCAPE '=' OR u.email LIKE ? ESCAPE '=')";
            $parameters[] = $pattern;
            $parameters[] = $pattern;
            $parameters[] = $pattern;
        }
        return $this->query($sql . ' ORDER BY b.amount_cents DESC, b.id ASC', $parameters)->fetchAll(PDO::FETCH_ASSOC);
    }
}
