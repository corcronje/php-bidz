<?php
class AuctionReport
{
    private $db;
    private $auctionId = null;

    public function __construct($db) { $this->db = $db; }

    private function query($sql, $parameters = array())
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($parameters);
        return $statement;
    }

    public function auctions()
    {
        return $this->query('SELECT id, title FROM auctions ORDER BY title, id')->fetchAll(PDO::FETCH_ASSOC);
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

    private function scope($prefix)
    {
        // Keep the optional auction clause and its bound value aligned in every report query.
        return $this->auctionId === null ? '' : $prefix . ' ai.auction_id = ?';
    }

    private function scopeParameters()
    {
        return $this->auctionId === null ? array() : array($this->auctionId);
    }

    public function summary()
    {
        return $this->query("SELECT COUNT(*) AS listed_count, COALESCE(SUM(ai.reserve_cents), 0) AS stock_cents, COALESCE(SUM(CASE WHEN ai.status = 'sold' THEN 1 ELSE 0 END), 0) AS sold_count, COALESCE(SUM(CASE WHEN ai.status = 'sold' THEN b.amount_cents ELSE 0 END), 0) AS sale_cents, COALESCE(SUM(CASE WHEN ai.status = 'unsold' THEN 1 ELSE 0 END), 0) AS unsold_count, COALESCE(SUM(CASE WHEN ai.status = 'unsold' THEN ai.reserve_cents ELSE 0 END), 0) AS unsold_stock_cents, COALESCE(SUM(CASE WHEN ai.status = 'sold' AND b.id IS NULL THEN 1 ELSE 0 END), 0) AS missing_accepted_count FROM auction_items ai LEFT JOIN bids b ON b.id = ai.accepted_bid_id AND b.auction_item_id = ai.id WHERE ai.status <> 'withdrawn'" . $this->scope(' AND'), $this->scopeParameters())->fetch(PDO::FETCH_ASSOC);
    }

    public function auctionTotals()
    {
        return $this->query("SELECT a.id, a.title, COUNT(ai.id) AS listed_count, COALESCE(SUM(ai.reserve_cents), 0) AS stock_cents, COALESCE(SUM(CASE WHEN ai.status = 'sold' THEN 1 ELSE 0 END), 0) AS sold_count, COALESCE(SUM(CASE WHEN ai.status = 'sold' THEN b.amount_cents ELSE 0 END), 0) AS sale_cents, COALESCE(SUM(CASE WHEN ai.status = 'unsold' THEN 1 ELSE 0 END), 0) AS unsold_count, COALESCE(SUM(CASE WHEN ai.status = 'unsold' THEN ai.reserve_cents ELSE 0 END), 0) AS unsold_stock_cents FROM auctions a LEFT JOIN auction_items ai ON ai.auction_id = a.id AND ai.status <> 'withdrawn' LEFT JOIN bids b ON b.id = ai.accepted_bid_id AND b.auction_item_id = ai.id GROUP BY a.id, a.title ORDER BY a.starts_at DESC, a.id DESC")->fetchAll(PDO::FETCH_ASSOC);
    }

    public function topSales()
    {
        return $this->query("SELECT ai.id, a.title AS auction_title, l.lot_number, e.title AS item_title, ai.reserve_cents, CASE WHEN ai.reserve_cents IS NULL THEN 'No reserve' WHEN b.amount_cents < ai.reserve_cents THEN 'Below reserve' ELSE 'Reserve met' END AS reserve_result, b.amount_cents FROM auction_items ai JOIN bids b ON b.id = ai.accepted_bid_id AND b.auction_item_id = ai.id JOIN auctions a ON a.id = ai.auction_id JOIN lots l ON l.id = ai.lot_id JOIN equipment_items e ON e.id = ai.equipment_item_id WHERE ai.status = 'sold'" . $this->scope(' AND') . ' ORDER BY b.amount_cents DESC, ai.id ASC LIMIT 10', $this->scopeParameters())->fetchAll(PDO::FETCH_ASSOC);
    }

    public function highestBids()
    {
        return $this->query("SELECT ai.id, ai.status, a.title AS auction_title, l.lot_number, e.title AS item_title, ai.reserve_cents, b.id AS bid_id, b.amount_cents, b.bidder_id, b.placed_at, CASE WHEN b.id IS NULL THEN 'No bids' WHEN ai.reserve_cents IS NULL THEN 'No reserve' WHEN b.amount_cents < ai.reserve_cents THEN 'Below reserve' ELSE 'Reserve met' END AS reserve_result FROM auction_items ai JOIN auctions a ON a.id = ai.auction_id JOIN lots l ON l.id = ai.lot_id JOIN equipment_items e ON e.id = ai.equipment_item_id LEFT JOIN bids b ON b.id = (SELECT b2.id FROM bids b2 WHERE b2.auction_item_id = ai.id ORDER BY b2.amount_cents DESC, b2.id ASC LIMIT 1)" . $this->scope(' WHERE') . ' ORDER BY ai.id ASC', $this->scopeParameters())->fetchAll(PDO::FETCH_ASSOC);
    }

    public function bidHistory()
    {
        return $this->query('SELECT ai.id AS item_id, ai.status, a.title AS auction_title, l.lot_number, e.title AS item_title, b.id AS bid_id, b.amount_cents, b.placed_at, u.id AS bidder_id, u.first_name, u.last_name, u.email FROM bids b JOIN auction_items ai ON ai.id = b.auction_item_id JOIN auctions a ON a.id = ai.auction_id JOIN lots l ON l.id = ai.lot_id JOIN equipment_items e ON e.id = ai.equipment_item_id JOIN users u ON u.id = b.bidder_id' . $this->scope(' WHERE') . ' ORDER BY b.placed_at DESC, b.id DESC', $this->scopeParameters())->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function digits($value)
    {
        if ((!is_string($value) && !is_int($value)) || !preg_match('/^[0-9]+$/D', (string)$value)) {
            throw new InvalidArgumentException('Invalid report amount.');
        }
        $value = ltrim((string)$value, '0');
        return $value === '' ? '0' : $value;
    }

    private static function compare($left, $right)
    {
        if (strlen($left) != strlen($right)) { return strlen($left) < strlen($right) ? -1 : 1; }
        return strcmp($left, $right);
    }

    private static function subtract($left, $right)
    {
        $result = ''; $borrow = 0; $j = strlen($right) - 1;
        for ($i = strlen($left) - 1; $i >= 0; $i--, $j--) {
            $digit = ord($left[$i]) - 48 - $borrow - ($j >= 0 ? ord($right[$j]) - 48 : 0);
            $borrow = $digit < 0 ? 1 : 0;
            if ($borrow) { $digit += 10; }
            $result = chr(48 + $digit) . $result;
        }
        return self::digits($result);
    }

    private static function increment($value)
    {
        $result = ''; $carry = 1;
        for ($i = strlen($value) - 1; $i >= 0; $i--) {
            $digit = ord($value[$i]) - 48 + $carry;
            $carry = $digit >= 10 ? 1 : 0;
            $result = chr(48 + ($digit % 10)) . $result;
        }
        return $carry ? '1' . $result : $result;
    }

    /* Percentage rounded half up to two places, using decimal integer strings. */
    public static function percentage($numerator, $denominator)
    {
        $numerator = self::digits($numerator);
        $denominator = self::digits($denominator);
        if ($denominator === '0') { return null; }
        $dividend = $numerator . '0000';
        $remainder = '0'; $quotient = '';
        for ($i = 0; $i < strlen($dividend); $i++) {
            $remainder = self::digits($remainder . $dividend[$i]);
            $digit = 0;
            while (self::compare($remainder, $denominator) >= 0) {
                $remainder = self::subtract($remainder, $denominator);
                $digit++;
            }
            $quotient .= chr(48 + $digit);
        }
        $quotient = self::digits($quotient);
        if (self::compare($remainder, self::subtract($denominator, $remainder)) >= 0) {
            $quotient = self::increment($quotient);
        }
        $quotient = str_pad($quotient, 3, '0', STR_PAD_LEFT);
        return substr($quotient, 0, -2) . '.' . substr($quotient, -2);
    }

    public static function formatCents($value)
    {
        $digits = str_pad(self::digits($value), 3, '0', STR_PAD_LEFT);
        $whole = substr($digits, 0, -2); $groups = array();
        while (strlen($whole) > 3) {
            array_unshift($groups, substr($whole, -3));
            $whole = substr($whole, 0, -3);
        }
        array_unshift($groups, $whole);
        return 'R ' . implode(',', $groups) . '.' . substr($digits, -2);
    }
}
