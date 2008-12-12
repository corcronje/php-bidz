<?php
/* Item administration and private JPEG storage. */
class ItemException extends Exception {}
class ItemNotFoundException extends ItemException {}
class ItemConflictException extends ItemException {}

class ItemManager
{
    const MAX_IMAGE_BYTES = 10485760;
    const MAX_IMAGES = 5;

    var $db;

    function ItemManager($db) { $this->db = $db; }
    function __construct($db) { $this->ItemManager($db); }

    static function validImageId($id)
    {
        return is_string($id) && preg_match('/\A[1-9][0-9]{0,9}\z/', $id)
            && (strlen($id) < 10 || strcmp($id, '4294967295') <= 0);
    }

    static function validateFields($input, &$errors)
    {
        $fields = array('title' => '', 'description' => '', 'manufacturer' => '', 'model' => '', 'serial_number' => '', 'manufacture_year' => '');
        foreach ($fields as $name => $unused) {
            if (!isset($input[$name]) || !is_string($input[$name])) {
                $errors[] = 'Invalid ' . $name . '.';
            } else {
                $fields[$name] = trim($input[$name]);
                if ($name == 'description') {
                    if (strlen($fields[$name]) > 65535) $errors[] = 'Description is too long.';
                    if (!preg_match('//u', $fields[$name])) $errors[] = 'Invalid UTF-8 in description.';
                } else {
                    $limit = $name == 'title' ? 190 : ($name == 'manufacture_year' ? 4 : 100);
                    $length = preg_match_all('/./us', $fields[$name], $matches);
                    if ($length === false) $errors[] = 'Invalid UTF-8 in ' . $name . '.';
                    elseif ($length > $limit) $errors[] = ucfirst($name) . ' is too long.';
                }
            }
        }
        if ($fields['title'] === '') $errors[] = 'Title is required.';
        if ($fields['manufacture_year'] !== '' && (!preg_match('/\A[0-9]{4}\z/', $fields['manufacture_year']) || (int) $fields['manufacture_year'] < 1800 || (int) $fields['manufacture_year'] > (int) date('Y') + 1)) $errors[] = 'Enter a valid manufacture year.';
        return $fields;
    }

    static function iniBytes($value)
    {
        $value = trim($value);
        if ($value === '') return 0;
        $number = (float) $value;
        $suffix = strtolower(substr($value, -1));
        if ($suffix == 'g') $number *= 1024;
        if ($suffix == 'g' || $suffix == 'm') $number *= 1024;
        if ($suffix == 'g' || $suffix == 'm' || $suffix == 'k') $number *= 1024;
        return $number;
    }

    static function postTooLarge($length, $limit)
    {
        $max = self::iniBytes($limit);
        return $max > 0 && is_numeric($length) && (float) $length > $max;
    }

    static function isJpegImageInfo($info)
    {
        // Both the detected type and MIME must identify the uploaded file as JPEG.
        return is_array($info) && isset($info[2]) && $info[2] == IMAGETYPE_JPEG
            && isset($info['mime']) && $info['mime'] === 'image/jpeg';
    }

    static function validateUpload($file, &$errors)
    {
        if (!is_array($file) || !isset($file['error']) || is_array($file['error'])) {
            $errors[] = 'Invalid upload.'; return false;
        }
        $error = (int) $file['error'];
        if ($error == UPLOAD_ERR_NO_FILE) return false;
        if ($error == UPLOAD_ERR_INI_SIZE || $error == UPLOAD_ERR_FORM_SIZE) {
            $errors[] = 'An image exceeds the server upload limit.'; return false;
        }
        if ($error != UPLOAD_ERR_OK) { $errors[] = 'Image upload failed (error ' . $error . ').'; return false; }
        if (!isset($file['tmp_name']) || !is_string($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            $errors[] = 'Invalid uploaded file.'; return false;
        }
        $size = @filesize($file['tmp_name']);
        if ($size === false || $size < 1 || $size > self::MAX_IMAGE_BYTES) {
            $errors[] = 'Images must be at most 10 MB.'; return false;
        }
        $info = @getimagesize($file['tmp_name']);
        if (!self::isJpegImageInfo($info)) {
            $errors[] = 'Only JPEG images are allowed.'; return false;
        }
        if (!isset($file['name']) || !is_string($file['name'])) { $errors[] = 'Invalid image filename.'; return false; }
        $filename = basename(str_replace('\\', '/', $file['name']));
        $filename = preg_replace('/[\x00-\x1f\x7f]/', '', $filename);
        if ($filename === '') $filename = 'image.jpg';
        $filename = substr($filename, 0, 255);
        return array('tmp_name' => $file['tmp_name'], 'size' => $size, 'width' => $info[0], 'height' => $info[1], 'filename' => $filename);
    }

    static function storageDir()
    {
        if (!defined('BIDZ_IMAGE_STORAGE_DIR') || !is_string(BIDZ_IMAGE_STORAGE_DIR)) throw new ItemException('Image storage is not configured.');
        $root = isset($_SERVER['DOCUMENT_ROOT']) ? $_SERVER['DOCUMENT_ROOT'] : false;
        return self::resolveStorageDir(BIDZ_IMAGE_STORAGE_DIR, $root);
    }

    static function resolveStorageDir($configured, $documentRoot)
    {
        $dir = realpath($configured);
        $root = is_string($documentRoot) && $documentRoot !== '' ? realpath($documentRoot) : false;
        if ($dir === false || !is_dir($dir) || $root === false) throw new ItemException('Cannot verify private image storage.');
        $dir = rtrim($dir, DIRECTORY_SEPARATOR);
        $root = rtrim($root, DIRECTORY_SEPARATOR);
        if ($root === '' || $dir === $root || strpos($dir . DIRECTORY_SEPARATOR, $root . DIRECTORY_SEPARATOR) === 0) {
            throw new ItemException('Image storage must be outside the document root.');
        }
        $path = rtrim($configured, DIRECTORY_SEPARATOR);
        clearstatcache();
        while ($path !== '' && $path !== '.') {
            $parent = dirname($path);
            if (is_link($path)) {
                $resolvedParent = realpath($parent);
                if ($resolvedParent === false) throw new ItemException('Cannot verify private image storage.');
                $resolvedParent = rtrim($resolvedParent, DIRECTORY_SEPARATOR);
                if ($resolvedParent === $root || strpos($resolvedParent . DIRECTORY_SEPARATOR, $root . DIRECTORY_SEPARATOR) === 0) {
                    throw new ItemException('Image storage must be outside the document root.');
                }
            }
            if ($parent === $path) break;
            $path = $parent;
        }
        return $dir;
    }

    static function imagePath($name, $allowMissing = false)
    {
        return self::resolveImagePath(self::storageDir(), $name, $allowMissing);
    }

    static function resolveImagePath($dir, $name, $allowMissing)
    {
        if (!is_string($name) || !preg_match('/\A[0-9a-f]{40}\.jpg\z/', $name)) throw new ItemException('Invalid image metadata.');
        $path = $dir . DIRECTORY_SEPARATOR . $name;
        clearstatcache();
        if (is_link($path)) throw new ItemException('Invalid image file.');
        if (!file_exists($path)) {
            if ($allowMissing && is_readable($dir) && is_executable($dir)) return null;
            throw new ItemException('Image file is unavailable.');
        }
        $real = realpath($path);
        if ($real === false || dirname($real) !== $dir || !is_file($real)) throw new ItemException('Image file is unavailable.');
        return $real;
    }

    static function store($upload)
    {
        $dir = self::storageDir();
        $random = @fopen('/dev/urandom', 'rb');
        if (!$random) throw new ItemException('Secure filename generation is unavailable.');
        $bytes = '';
        while (strlen($bytes) < 20 && !feof($random)) {
            $part = fread($random, 20 - strlen($bytes));
            if ($part === false || $part === '') break;
            $bytes .= $part;
        }
        fclose($random);
        if (strlen($bytes) != 20) throw new ItemException('Secure filename generation failed.');
        $name = bin2hex($bytes) . '.jpg';
        $path = $dir . DIRECTORY_SEPARATOR . $name;
        if (file_exists($path) || is_link($path) || !move_uploaded_file($upload['tmp_name'], $path)) throw new ItemException('Could not store image.');
        if (!@chmod($path, 0600)) {
            if (!@unlink($path)) throw new ItemException('Could not secure or remove the uploaded image.');
            throw new ItemException('Could not secure the uploaded image.');
        }
        return $name;
    }

    function item($id, $lock)
    {
        $sql = 'SELECT id, title, description, manufacturer, model, serial_number, manufacture_year FROM equipment_items WHERE id = ?';
        if ($lock) $sql .= ' FOR UPDATE';
        $q = $this->db->prepare($sql); $q->execute(array($id));
        return $q->fetch(PDO::FETCH_ASSOC);
    }

    function images($id)
    {
        $q = $this->db->prepare('SELECT id, equipment_item_id, display_order, storage_path, original_filename, mime_type, byte_size, width, height FROM equipment_images WHERE equipment_item_id = ? ORDER BY display_order, id');
        $q->execute(array($id)); return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    function image($id)
    {
        $q = $this->db->prepare('SELECT id, equipment_item_id, display_order, storage_path, original_filename, mime_type, byte_size, width, height FROM equipment_images WHERE id = ?');
        $q->execute(array($id)); return $q->fetch(PDO::FETCH_ASSOC);
    }

    function publicImage($id)
    {
        $q = $this->db->prepare("SELECT im.id, im.storage_path, im.mime_type, im.byte_size FROM equipment_images im WHERE im.id = ? AND EXISTS (SELECT 1 FROM auction_items ai JOIN auctions a ON a.id = ai.auction_id WHERE ai.equipment_item_id = im.equipment_item_id AND a.status <> 'closed')");
        $q->execute(array($id)); return $q->fetch(PDO::FETCH_ASSOC);
    }

    static function withoutImagesFilter($input)
    {
        if (!array_key_exists('without_images', $input)) return false;
        $value = $input['without_images'];
        if (!is_string($value) || !in_array($value, array('', '0', '1'), true)) {
            throw new InvalidArgumentException('Invalid image filter.');
        }
        return $value === '1';
    }

    function all($search = '', $withoutImages = false)
    {
        $sql = 'SELECT id, title, description, manufacturer, model, manufacture_year, (SELECT COUNT(*) FROM equipment_images im WHERE im.equipment_item_id = e.id) AS image_count FROM equipment_items e';
        $parameters = array();
        $conditions = array();
        if ($search !== '') {
            // Escape the escape character and LIKE wildcards so the search stays literal.
            $pattern = '%' . str_replace(array('=', '%', '_'), array('==', '=%', '=_'), $search) . '%';
            $conditions[] = "(title LIKE ? ESCAPE '=' OR description LIKE ? ESCAPE '=' OR manufacturer LIKE ? ESCAPE '=' OR model LIKE ? ESCAPE '=' OR serial_number LIKE ? ESCAPE '=' OR manufacture_year LIKE ? ESCAPE '=')";
            $parameters = array($pattern, $pattern, $pattern, $pattern, $pattern, $pattern);
        }
        if ($withoutImages) {
            $conditions[] = 'NOT EXISTS (SELECT 1 FROM equipment_images im WHERE im.equipment_item_id = e.id)';
        }
        if ($conditions) $sql .= ' WHERE ' . implode(' AND ', $conditions);
        $q = $this->db->prepare($sql . ' ORDER BY id DESC');
        $q->execute($parameters);
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    function cleanup($names)
    {
        $failed = false;
        foreach ($names as $name) {
            try {
                $path = self::imagePath($name, true);
                if ($path !== null && !@unlink($path) && self::imagePath($name, true) !== null) $failed = true;
            }
            catch (Exception $e) { $failed = true; }
        }
        if ($failed) throw new ItemException('Database operation completed, but an image file could not be removed from private storage.');
    }

    function save($id, $fields, $uploads)
    {
        $stored = array();
        $now = gmdate('Y-m-d H:i:s');
        $this->db->beginTransaction();
        try {
            if ($id) {
                if (!$this->item($id, true)) throw new ItemException('Item not found.');
                $images = $this->images($id);
                if (count($images) + count($uploads) > self::MAX_IMAGES) throw new ItemException('An item may have at most five images.');
                $q = $this->db->prepare('UPDATE equipment_items SET title = ?, description = ?, manufacturer = ?, model = ?, serial_number = ?, manufacture_year = ?, updated_at = ? WHERE id = ?');
                $q->execute(array($fields['title'], $fields['description'], $fields['manufacturer'], $fields['model'], $fields['serial_number'], $fields['manufacture_year'] === '' ? null : $fields['manufacture_year'], $now, $id));
            } else {
                if (count($uploads) > self::MAX_IMAGES) throw new ItemException('An item may have at most five images.');
                $q = $this->db->prepare('INSERT INTO equipment_items (title, description, manufacturer, model, serial_number, manufacture_year, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
                $q->execute(array($fields['title'], $fields['description'], $fields['manufacturer'], $fields['model'], $fields['serial_number'], $fields['manufacture_year'] === '' ? null : $fields['manufacture_year'], $now, $now));
                $id = $this->db->lastInsertId();
                if (!$id) throw new ItemException('Could not create item.');
                $images = array();
            }
            $position = 0;
            foreach ($images as $image) $position = max($position, (int) $image['display_order']);
            foreach ($uploads as $upload) {
                $name = self::store($upload); $stored[] = $name; $position++;
                $q = $this->db->prepare('INSERT INTO equipment_images (equipment_item_id, display_order, storage_path, original_filename, mime_type, byte_size, width, height, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
                $q->execute(array($id, $position, $name, $upload['filename'], 'image/jpeg', $upload['size'], $upload['width'], $upload['height'], $now));
            }
            if (!$this->db->commit()) throw new ItemException('Could not save item.');
        } catch (Exception $e) {
            try { $this->db->rollBack(); } catch (Exception $rollback) {}
            if (count($stored)) {
                try { $this->cleanup($stored); } catch (Exception $cleanup) { throw new ItemException('Save failed and an uploaded image could not be removed from private storage.'); }
            }
            throw $e;
        }
        return $id;
    }

    function deleteItem($id)
    {
        $this->db->beginTransaction();
        try {
            if (!$this->item($id, true)) throw new ItemException('Item not found.');
            $q = $this->db->prepare('SELECT id FROM auction_items WHERE equipment_item_id = ? LIMIT 1 FOR UPDATE');
            $q->execute(array($id));
            if ($q->fetch(PDO::FETCH_ASSOC)) throw new ItemConflictException('Remove this item from its auction before deleting it.');
            $images = $this->images($id); $names = array();
            foreach ($images as $image) { self::imagePath($image['storage_path'], true); $names[] = $image['storage_path']; }
            $q = $this->db->prepare('DELETE FROM equipment_images WHERE equipment_item_id = ?'); $q->execute(array($id));
            $q = $this->db->prepare('DELETE FROM equipment_items WHERE id = ?'); $q->execute(array($id));
            if (!$this->db->commit()) throw new ItemException('Could not delete item.');
        } catch (Exception $e) {
            try { $this->db->rollBack(); } catch (Exception $rollback) {}
            throw $e;
        }
        $this->cleanup($names);
    }

    function moveImage($itemId, $imageId, $direction)
    {
        if ($direction !== 'up' && $direction !== 'down') throw new InvalidArgumentException('Invalid image direction.');
        $this->db->beginTransaction();
        try {
            if (!$this->item($itemId, true)) throw new ItemNotFoundException('Item not found.');
            $q = $this->db->prepare('SELECT id, display_order FROM equipment_images WHERE equipment_item_id = ? ORDER BY display_order, id FOR UPDATE');
            $q->execute(array($itemId));
            $images = $q->fetchAll(PDO::FETCH_ASSOC);
            $position = null;
            foreach ($images as $index => $image) {
                if ((string) $image['id'] === (string) $imageId) $position = $index;
            }
            if ($position === null) throw new ItemNotFoundException('Image not found.');
            $next = $position + ($direction === 'up' ? -1 : 1);
            if ($next >= 0 && $next < count($images)) {
                $image = $images[$position];
                $images[$position] = $images[$next];
                $images[$next] = $image;
                // Resequence to handle gaps after deletion and tied legacy positions.
                $q = $this->db->prepare('UPDATE equipment_images SET display_order = ? WHERE id = ? AND equipment_item_id = ?');
                foreach ($images as $index => $image) {
                    $q->execute(array($index + 1, $image['id'], $itemId));
                }
            }
            if (!$this->db->commit()) throw new ItemException('Could not move image.');
        } catch (Exception $e) {
            try { $this->db->rollBack(); } catch (Exception $rollback) {}
            throw $e;
        }
    }

    function changeImage($itemId, $imageId, $upload)
    {
        $newName = null; $oldName = null;
        $this->db->beginTransaction();
        try {
            if (!$this->item($itemId, true)) throw new ItemException('Item not found.');
            $image = $this->image($imageId);
            if (!$image || (int) $image['equipment_item_id'] != $itemId) throw new ItemException('Image not found.');
            $oldName = $image['storage_path']; self::imagePath($oldName, true);
            if ($upload !== null) {
                $newName = self::store($upload);
                $q = $this->db->prepare('UPDATE equipment_images SET storage_path = ?, original_filename = ?, mime_type = ?, byte_size = ?, width = ?, height = ? WHERE id = ? AND equipment_item_id = ?');
                $q->execute(array($newName, $upload['filename'], 'image/jpeg', $upload['size'], $upload['width'], $upload['height'], $imageId, $itemId));
            } else {
                $q = $this->db->prepare('DELETE FROM equipment_images WHERE id = ? AND equipment_item_id = ?');
                $q->execute(array($imageId, $itemId));
            }
            if (!$this->db->commit()) throw new ItemException('Could not change image.');
        } catch (Exception $e) {
            try { $this->db->rollBack(); } catch (Exception $rollback) {}
            if ($newName !== null) {
                try { $this->cleanup(array($newName)); } catch (Exception $cleanup) { throw new ItemException('Image change failed and the new image could not be removed from private storage.'); }
            }
            throw $e;
        }
        $this->cleanup(array($oldName));
    }
}
