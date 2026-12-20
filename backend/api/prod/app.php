<?php
// This file is NOT a direct entry point. It is included by api_dev.php for development.
// It assumes that $pdo, $method, and $segments variables are already defined.

// --- Public Routes (No Authentication Required) ---

// Handles POST /login
if (!empty($segments) && $segments[0] === 'login' && $method === 'POST') {
    $data = parse_json_request();
    $username = $data['username'] ?? null;
    $password = $data['password'] ?? null;

    if (!$username || !$password) {
        json_response(['error' => 'Username and password are required'], 400);
    }

    $stmt = $pdo->prepare('SELECT id, username, password, name, role FROM users WHERE username = ?');
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password'])) {
        // Password is correct, generate JWT
        $token = create_jwt($user);
        unset($user['password']); // Do not send password hash to client
        json_response(['token' => $token, 'user' => $user]);
    } else {
        json_response(['error' => 'Invalid credentials'], 401);
    }
}

// --- Authentication Wall ---
// Any route defined below this line requires a valid JWT.
$current_user = validate_jwt();

// --- Protected Routes ---

// Handles /commands/*
if (!empty($segments) && $segments[0] === 'commands') {
    // --- [C]RUD: CREATE a new command ---
    // Handles POST /commands
    if ($method === 'POST' && count($segments) === 1) {
        // Support multipart/form-data for file uploads
        $data = $_POST;
        // if JSON body
        if (empty($data)) $data = parse_json_request();

        $command_number = $data['command_number'] ?? null;
        $title = $data['title'] ?? null;
        $date_received = $data['date_received'] ?? null;
        $type = $data['type'] ?? null;
        $document_type = $data['document_type'] ?? 'คำสั่ง';
        $agency = $data['agency'] ?? null;
        $budget = (isset($data['budget']) && $data['budget'] !== '') ? $data['budget'] : null;
        $details = $data['details'] ?? null;
        $status = $data['status'] ?? 'In Progress';

        if (!$command_number || !$title || !$date_received || !$type) {
            json_response(['error' => 'Missing required fields'], 400);
        }

        try {
            $pdo->beginTransaction();

            $user_id = $current_user->id; // Get user ID from JWT
            list($fiscal_year, $fiscal_half) = compute_fiscal_from_date($date_received);

            // Step 1: Insert command data with a NULL file_path first.
            $stmt = $pdo->prepare(
                'INSERT INTO commands (command_number, title, date_received, `type`, document_type, agency, budget, details, `status`, fiscal_year, fiscal_half, file_path, user_id) 
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, ?)'
            );
            $stmt->execute([$command_number, $title, $date_received, $type, $document_type, $agency, $budget, $details, $status, $fiscal_year, $fiscal_half, $user_id]);
            $id = $pdo->lastInsertId();

            // Step 2: Handle the file upload.
            $file_path = handle_file_upload('file');

            // Step 3: If upload was successful, update the record with the file path.
            if ($file_path) {
                $update_stmt = $pdo->prepare('UPDATE commands SET file_path = ? WHERE id = ?');
                $update_stmt->execute([$file_path, $id]);
            }

            // If everything is successful, commit the transaction.
            $pdo->commit();

            // Fetch the final, complete record to return to the client.
            $stmt = $pdo->prepare('SELECT * FROM commands WHERE id = ?');
            $stmt->execute([$id]);
            json_response($stmt->fetch());

        } catch (Exception $e) {
            // If any error occurs, roll back the transaction.
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            // Also, attempt to delete the orphaned file if it was already moved.
            if (!empty($file_path) && file_exists(__DIR__ . '/../' . $file_path)) {
                @unlink(__DIR__ . '/../' . $file_path);
            }
            json_response(['error' => 'Database error during command creation', 'message' => $e->getMessage()], 500);
        }
    }

    // --- C[R]UD: READ a list of commands ---
    // Handles GET /commands with filtering, pagination, and search
    if ($method === 'GET' && count($segments) === 1) {
        // Filters: type, status, fiscal_year, fiscal_half, page, limit
        $params = $_GET;

        // Pagination
        $page = isset($params['page']) ? max(1, intval($params['page'])) : 1;
        $limit = isset($params['limit']) ? max(1, intval($params['limit'])) : 10; // Default 10 per page
        $offset = ($page - 1) * $limit;

        $where = [];
        $values = [];
        // Search term 'q'
        if (!empty($params['q'])) {
            $q = '%' . $params['q'] . '%';
            $where[] = '(command_number LIKE ? OR title LIKE ? OR details LIKE ?)';
            $values[] = $q;
            $values[] = $q;
            $values[] = $q;
        }
        if (!empty($params['type'])) { $where[] = '`type` = ?'; $values[] = $params['type']; }
        if (!empty($params['status'])) { $where[] = '`status` = ?'; $values[] = $params['status']; }
        if (!empty($params['fiscal_year'])) { $where[] = 'fiscal_year = ?'; $values[] = $params['fiscal_year']; }
        if (!empty($params['fiscal_half'])) { $where[] = 'fiscal_half = ?'; $values[] = $params['fiscal_half']; }

        // --- Authorization: Filter by user_id for all users ---
        $where[] = 'user_id = ?'; $values[] = $current_user->id;

        $where_clause = $where ? ' WHERE ' . implode(' AND ', $where) : '';

        // Get total count for pagination
        $count_sql = 'SELECT COUNT(*) FROM commands' . $where_clause;
        $count_stmt = $pdo->prepare($count_sql);
        $count_stmt->execute($values);
        $total_rows = $count_stmt->fetchColumn();

        // Get paginated data
        $data_sql = 'SELECT * FROM commands' . $where_clause . ' ORDER BY date_received DESC, id DESC LIMIT ? OFFSET ?';
        $stmt = $pdo->prepare($data_sql);

        // Bind all parameters with correct types
        $param_index = 1;
        foreach ($values as $value) {
            $stmt->bindValue($param_index++, $value); // Bind filter values
        }
        $stmt->bindValue($param_index++, $limit, PDO::PARAM_INT); // Bind LIMIT
        $stmt->bindValue($param_index++, $offset, PDO::PARAM_INT); // Bind OFFSET

        $stmt->execute();
        $rows = $stmt->fetchAll();

        // Return structured response
        json_response(['data' => $rows, 'total' => (int)$total_rows, 'page' => $page, 'limit' => $limit]);
    }

    // --- C[R]UD: READ a single command by ID ---
    // Handles GET /commands/:id
    if ($method === 'GET' && count($segments) === 2) {
        $id = intval($segments[1]);
        $sql = 'SELECT * FROM commands WHERE id = ? AND user_id = ?';
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$id, $current_user->id]);
        $row = $stmt->fetch();
        if (!$row) { json_response(['error'=>'Not found'], 404); }
        json_response($row);
    }

    // --- CR[U]D: UPDATE an existing command ---
    // Handles PUT /commands/:id (for JSON data) and POST /commands/:id (for multipart/form-data file updates)
    if (($method === 'PUT' || $method === 'POST') && count($segments) === 2) {
        // Accept both PUT and POST for updates (POST with _method=PUT possible)
        $id = intval($segments[1]);
        // If request is multipart/form-data (file upload), use $_POST/$_FILES; else parse JSON for PUT

        // --- Authorization: Check ownership before update for all users ---
        $stmt = $pdo->prepare('SELECT user_id FROM commands WHERE id = ?');
        $stmt->execute([$id]);
        $owner_id = $stmt->fetchColumn();
        if ($owner_id === false) {
            json_response(['error' => 'Not found'], 404);
        }
        if ($owner_id != $current_user->id) {
            json_response(['error' => 'Forbidden: You do not have permission to update this item.'], 403);
        }

        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
        $data = [];
        if (strpos($contentType, 'multipart/form-data') !== false) {
            $data = $_POST;
            // handle file replacement
            $new_file = handle_file_upload('file');
            if ($new_file) {
                // delete old file if present
                $stmt = $pdo->prepare('SELECT file_path FROM commands WHERE id = ?');
                $stmt->execute([$id]);
                $old = $stmt->fetchColumn();
                if ($old) {
                    $oldpath = __DIR__ . '/../' . $old; // old is 'uploads/xxx'
                    if (file_exists($oldpath)) @unlink($oldpath);
                }
                $data['file_path'] = $new_file;
            }
        } else {
            $data = parse_json_request();
            if (empty($data) && ($_SERVER['CONTENT_TYPE']??'') === 'application/x-www-form-urlencoded') {
                parse_str(file_get_contents('php://input'), $data);
            }
        }

        // Allow partial updates of fields
        $allowed = ['command_number','title','date_received','type','document_type','agency','budget','details','status','file_path'];
        $sets = [];
        $values = [];
        foreach ($allowed as $f) {
            if (isset($data[$f])) {
                $current_value = $data[$f];
                // Ensure empty budget string becomes a proper PHP null for the database
                if ($f === 'budget' && $current_value === '') {
                    $current_value = null;
                }
                $sets[] = "$f = ?";
                $values[] = $current_value;
            }
        }

        if (isset($data['date_received'])) {
            list($fy,$fh) = compute_fiscal_from_date($data['date_received']);
            $sets[] = 'fiscal_year = ?'; $values[] = $fy;
            $sets[] = 'fiscal_half = ?'; $values[] = $fh;
        }

        try {
            if (!$sets) { json_response(['error'=>'No fields to update'], 400); }
            $values[] = $id;
            $sql = 'UPDATE commands SET ' . implode(', ', $sets) . ' WHERE id = ?';
            $stmt = $pdo->prepare($sql);
            $stmt->execute($values);
            $stmt = $pdo->prepare('SELECT * FROM commands WHERE id = ?');
            $stmt->execute([$id]);
            json_response($stmt->fetch());
        } catch (PDOException $e) {
            json_response(['error' => 'Database error during command update', 'message' => $e->getMessage()], 500);
        } catch (Exception $e) {
            json_response(['error' => 'Server error during command update', 'message' => $e->getMessage()], 500);
        }
    }

    // --- CRU[D]: DELETE a command ---
    // Handles DELETE /commands/:id
    if ($method === 'DELETE' && count($segments) === 2) {
        $id = intval($segments[1]);

        try {
            // --- Authorization: Check ownership before delete for all users ---
            $stmt = $pdo->prepare('SELECT user_id FROM commands WHERE id = ?');
            $stmt->execute([$id]);
            $owner_id = $stmt->fetchColumn();
            if ($owner_id === false) {
                // Item doesn't exist, let the final check handle the 404
            } else if ($owner_id != $current_user->id) {
                json_response(['error' => 'Forbidden: You do not have permission to delete this item.'], 403);
            }

            // First, get the file_path to delete the associated file
            $stmt = $pdo->prepare('SELECT file_path FROM commands WHERE id = ?');
            $stmt->execute([$id]);
            $file_path = $stmt->fetchColumn();

            if ($file_path) {
                $full_path = __DIR__ . '/../' . $file_path;
                if (file_exists($full_path)) {
                    @unlink($full_path);
                }
            }

            // Then, delete the record from the database
            $stmt = $pdo->prepare('DELETE FROM commands WHERE id = ?');
            $stmt->execute([$id]);

            if ($stmt->rowCount() > 0) {
                json_response(['message' => 'Command deleted successfully']);
            } else {
                json_response(['error' => 'Command not found'], 404);
            }
        } catch (PDOException $e) {
            json_response(['error' => 'Database error during command deletion', 'message' => $e->getMessage()], 500);
        }
    }
}

// --- File Serving Route ---
// Handles GET /uploads/<filename> to serve uploaded files.
if (!empty($segments) && $segments[0] === 'uploads' && isset($segments[1]) && $method === 'GET') {
    $filename = basename($segments[1]);
    $full = __DIR__ . '/../uploads/' . $filename;
    if (!file_exists($full)) { json_response(['error'=>'File not found'], 404); }
    // Determine mime type
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $full);
    finfo_close($finfo);
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . filesize($full));
    readfile($full);
    exit;
}

// --- Summary Route ---
// Handles GET /summary to provide a statistical summary of commands.
if (!empty($segments) && $segments[0] === 'summary') {
    // Summarize number of commands by type and status for fiscal_year (optional param)
    // This route is now protected by the authentication wall above.

    $fy = $_GET['fiscal_year'] ?? null;
    $where = '';
    $values = [];
    if ($fy) { $where = ' WHERE fiscal_year = ?'; $values[] = $fy; }

    // --- Authorization: Filter by user_id for all users ---
    $where .= ($where ? ' AND ' : ' WHERE ') . 'user_id = ?'; $values[] = $current_user->id;

    $sql = "SELECT `type`, `status`, COUNT(*) as cnt FROM commands" . $where . " GROUP BY `type`,`status`";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($values);
    $rows = $stmt->fetchAll();

    $out = [];
    foreach ($rows as $r) {
        $t = $r['type']; $s = $r['status']; $c = (int)$r['cnt'];
        if (!isset($out[$t])) $out[$t] = ['In Progress'=>0,'Completed'=>0];
        $out[$t][$s] = $c;
    }
    json_response($out);
}

// If no route was matched, return a 404 Not Found error.
json_response(['error'=>'Not Found'], 404);

?>