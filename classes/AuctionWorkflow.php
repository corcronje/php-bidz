<?php

class AuctionWorkflow
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    public static function availability($status, $startsAt, $nowUtc)
    {
        if ($status == 'closed') {
            return 'closed';
        }
        return $startsAt > $nowUtc ? 'upcoming' : 'active';
    }

    public static function localToUtc($value, $timezone)
    {
        if (!is_string($value) || !preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2}) ([0-9]{2}):([0-9]{2})(?::([0-9]{2}))?$/D', $value, $parts)
            || !checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1])
            || (int)$parts[1] < 1000 || (int)$parts[4] > 23 || (int)$parts[5] > 59
            || (isset($parts[6]) && (int)$parts[6] > 59)) {
            throw new InvalidArgumentException('Enter a valid start in YYYY-MM-DD HH:MM[:SS] format.');
        }
        $normalized = strlen($value) == 16 ? $value . ':00' : $value;
        $local = new DateTime($normalized, new DateTimeZone($timezone));
        if ($local->format('Y-m-d H:i:s') != $normalized) {
            throw new InvalidArgumentException('The local start time does not exist in the site timezone.');
        }
        $local->setTimezone(new DateTimeZone('UTC'));
        $utc = $local->format('Y-m-d H:i:s');
        if ($utc < '1000-01-01 00:00:00' || $utc > '9999-12-31 23:59:59') {
            throw new InvalidArgumentException('The start time is outside the database date range.');
        }
        return $utc;
    }

    public static function utcToLocal($value, $timezone)
    {
        $date = new DateTime($value, new DateTimeZone('UTC'));
        $date->setTimezone(new DateTimeZone($timezone));
        return $date->format('Y-m-d H:i:s');
    }

    public static function zarToCents($value, $optional)
    {
        if ($optional && is_string($value) && trim($value) === '') {
            return null;
        }
        return BidzMoney::parseZar($value);
    }

    public static function positiveId($value)
    {
        return is_scalar($value) && preg_match('/^[1-9][0-9]*$/D', (string)$value)
            && strlen((string)$value) <= 10 && (strlen((string)$value) < 10 || strcmp((string)$value, '4294967295') <= 0);
    }

    private function query($sql, $parameters)
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($parameters);
        return $statement;
    }

    public function auctions($search, $includeClosed = true, $status = '', $includeInterestCounts = false)
    {
        // Escape LIKE metacharacters so search text is treated literally.
        $pattern = '%' . str_replace(array('=', '%', '_'), array('==', '=%', '=_'), $search) . '%';
        $sql = 'SELECT id, title, description, status, starts_at';
        if ($includeInterestCounts === true) {
            $sql .= ', (SELECT COUNT(*) FROM auction_interests i WHERE i.auction_id = auctions.id) AS interest_count';
            $sql .= ', (SELECT COUNT(*) FROM auction_interests i WHERE i.auction_id = auctions.id AND i.reminder_requested = 1) AS reminder_count';
        }
        $sql .= " FROM auctions WHERE (title LIKE ? ESCAPE '=' OR description LIKE ? ESCAPE '=')";
        $parameters = array($pattern, $pattern);
        if (!$includeClosed) {
            $sql .= " AND status <> 'closed'";
        }
        if ($status !== '') {
            $sql .= ' AND status = ?';
            $parameters[] = $status;
        }
        return $this->query($sql . ' ORDER BY starts_at DESC, id DESC', $parameters)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function bidderAuctions($bidderId, $search = '')
    {
        $sql = "SELECT a.id, a.title, a.description, a.status, a.starts_at, i.auction_id AS interest_auction_id, i.reminder_requested FROM auctions a LEFT JOIN auction_interests i ON i.auction_id = a.id AND i.bidder_id = ? WHERE a.status <> 'closed'";
        $parameters = array($bidderId);
        if ($search !== '') {
            // Escape LIKE metacharacters so search text is treated literally.
            $pattern = '%' . str_replace(array('=', '%', '_'), array('==', '=%', '=_'), $search) . '%';
            $sql .= " AND (a.title LIKE ? ESCAPE '=' OR a.description LIKE ? ESCAPE '=')";
            $parameters[] = $pattern;
            $parameters[] = $pattern;
        }
        return $this->query($sql . ' ORDER BY a.starts_at DESC, a.id DESC', $parameters)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function bidderBidHistory($bidderId, $search = '')
    {
        $sql = 'SELECT a.id AS auction_id, a.title AS auction_title, l.lot_number, l.title AS lot_title, e.title AS item_title, b.amount_cents, b.placed_at FROM bids b JOIN auction_items ai ON ai.id = b.auction_item_id JOIN auctions a ON a.id = ai.auction_id JOIN lots l ON l.id = ai.lot_id JOIN equipment_items e ON e.id = ai.equipment_item_id WHERE b.bidder_id = ?';
        $parameters = array($bidderId);
        if ($search !== '') {
            // Escape LIKE metacharacters so search text is treated literally.
            $pattern = '%' . str_replace(array('=', '%', '_'), array('==', '=%', '=_'), $search) . '%';
            $sql .= " AND (a.title LIKE ? ESCAPE '=' OR l.lot_number LIKE ? ESCAPE '=' OR l.title LIKE ? ESCAPE '=' OR e.title LIKE ? ESCAPE '=')";
            $parameters[] = $pattern;
            $parameters[] = $pattern;
            $parameters[] = $pattern;
            $parameters[] = $pattern;
        }
        return $this->query($sql . ' ORDER BY b.placed_at DESC, b.id DESC', $parameters)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function auction($id)
    {
        return $this->query('SELECT id, title, description, status, starts_at FROM auctions WHERE id = ?', array($id))->fetch(PDO::FETCH_ASSOC);
    }

    public function lots($id, $includeReserve = false)
    {
        $lots = $this->query('SELECT id, lot_number, title, description FROM lots WHERE auction_id = ? ORDER BY lot_number, id', array($id))->fetchAll(PDO::FETCH_ASSOC);
        $reserveColumn = $includeReserve === true ? ', ai.reserve_cents' : '';
        $items = $this->query('SELECT ai.id, ai.lot_id, ai.status, ai.minimum_opening_cents, ai.minimum_increment_cents' . $reserveColumn . ', (SELECT b.amount_cents FROM bids b WHERE b.auction_item_id = ai.id ORDER BY b.amount_cents DESC, b.id ASC LIMIT 1) AS highest_cents, e.id AS equipment_id, e.title, e.description, e.manufacturer, e.model, e.manufacture_year FROM auction_items ai JOIN equipment_items e ON e.id = ai.equipment_item_id WHERE ai.auction_id = ? ORDER BY ai.id', array($id))->fetchAll(PDO::FETCH_ASSOC);
        $images = $this->query('SELECT im.id, im.equipment_item_id, im.original_filename, im.mime_type, im.byte_size, im.width, im.height, im.display_order FROM equipment_images im JOIN auction_items ai ON ai.equipment_item_id = im.equipment_item_id WHERE ai.auction_id = ? ORDER BY im.display_order, im.id', array($id))->fetchAll(PDO::FETCH_ASSOC);
        // Group images by equipment, then items by lot, preserving the query order.
        $byItem = array();
        foreach ($images as $image) { $byItem[$image['equipment_item_id']][] = $image; }
        $byLot = array();
        foreach ($items as $item) {
            $item['images'] = isset($byItem[$item['equipment_id']]) ? $byItem[$item['equipment_id']] : array();
            $byLot[$item['lot_id']][] = $item;
        }
        foreach ($lots as $key => $lot) {
            $lots[$key]['items'] = isset($byLot[$lot['id']]) ? $byLot[$lot['id']] : array();
        }
        return $lots;
    }

    public function equipment($search = '')
    {
        $sql = 'SELECT id, title, manufacturer, model, manufacture_year FROM equipment_items';
        $parameters = array();
        if ($search !== '') {
            $pattern = '%' . str_replace(array('=', '%', '_'), array('==', '=%', '=_'), $search) . '%';
            $sql .= " WHERE (title LIKE ? ESCAPE '=' OR manufacturer LIKE ? ESCAPE '=' OR model LIKE ? ESCAPE '=' OR manufacture_year LIKE ? ESCAPE '=')";
            $parameters = array($pattern, $pattern, $pattern, $pattern);
        }
        return $this->query($sql . ' ORDER BY title, id', $parameters)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function saveAuction($id, $title, $description, $status, $startsAt)
    {
        if ($title === '' || strlen($title) > 190 || !in_array($status, array('scheduled', 'active', 'closed'), true)) {
            throw new InvalidArgumentException('Enter a title of at most 190 bytes and a valid status.');
        }
        if ($id === null) {
            $this->query('INSERT INTO auctions (title, description, status, starts_at, created_at, updated_at) VALUES (?, ?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())', array($title, $description, $status, $startsAt));
            return $this->db->lastInsertId();
        }
        $this->query('UPDATE auctions SET title = ?, description = ?, status = ?, starts_at = ?, updated_at = UTC_TIMESTAMP() WHERE id = ?', array($title, $description, $status, $startsAt, $id));
        return $id;
    }

    public function createLot($auctionId, $number, $title, $description)
    {
        if ($number === '' || strlen($number) > 50 || $title === '' || strlen($title) > 190) {
            throw new InvalidArgumentException('Enter a lot number (up to 50 bytes) and title (up to 190 bytes).');
        }
        $this->query('INSERT INTO lots (auction_id, lot_number, title, description) VALUES (?, ?, ?, ?)', array($auctionId, $number, $title, $description));
    }

    public function attachItem($auctionId, $lotId, $equipmentId, $reserve, $opening, $increment)
    {
        $cents = self::zarToCents($increment, false);
        if (BidzMoney::compareCents($cents, '0') <= 0) {
            throw new InvalidArgumentException('The bid increment must be greater than zero.');
        }
        $this->query('INSERT INTO auction_items (auction_id, lot_id, equipment_item_id, reserve_cents, minimum_opening_cents, minimum_increment_cents, status) VALUES (?, ?, ?, ?, ?, ?, ?)', array($auctionId, $lotId, $equipmentId, self::zarToCents($reserve, true), self::zarToCents($opening, false), $cents, 'active'));
    }

    public function interest($auctionId, $bidderId)
    {
        return $this->query('SELECT reminder_requested FROM auction_interests WHERE auction_id = ? AND bidder_id = ?', array($auctionId, $bidderId))->fetch(PDO::FETCH_ASSOC);
    }

    public function registerInterest($auctionId, $bidderId, $reminder)
    {
        // Lock the auction so closing or rescheduling cannot race this check.
        $this->db->beginTransaction();
        try {
            $auction = $this->query("SELECT id FROM auctions WHERE id = ? AND status <> 'closed' AND starts_at > UTC_TIMESTAMP() FOR UPDATE", array($auctionId))->fetch(PDO::FETCH_ASSOC);
            if (!$auction) {
                $this->db->rollBack();
                return false;
            }
            // The unique auction/bidder key keeps repeated requests to one row.
            $this->query('INSERT INTO auction_interests (auction_id, bidder_id, reminder_requested, created_at) VALUES (?, ?, ?, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE reminder_requested = VALUES(reminder_requested)', array($auctionId, $bidderId, $reminder ? 1 : 0));
            $this->db->commit();
            return true;
        } catch (Exception $exception) {
            $this->db->rollBack();
            throw $exception;
        }
    }

    public static function isDuplicate($exception)
    {
        return $exception instanceof PDOException && isset($exception->errorInfo[1]) && (int)$exception->errorInfo[1] == 1062;
    }
}
