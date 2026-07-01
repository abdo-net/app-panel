<?php
/**
 * NAS Reports AJAX Handlers
 */

session_start();

// التحقق من تسجيل الدخول
if (!isset($_SESSION['manager_logged_in']) || $_SESSION['manager_logged_in'] !== true) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

header('Content-Type: application/json');
require_once __DIR__ . '/../config.php';

if (!isset($_POST['action'])) {
    echo json_encode(['success' => false, 'message' => 'No action specified']);
    exit;
}

function formatBytes($bytes, $precision = 2) {
    if ($bytes <= 0) return '0 MB';
    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    $bytes = max($bytes, 0);
    $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
    $pow = min($pow, count($units) - 1);
    
    // We want at least MB for display consistency if it's small
    if ($pow < 2) {
        return round($bytes / (1024 * 1024), $precision) . ' MB';
    }
    
    $bytes /= pow(1024, $pow);
    return round($bytes, $precision) . ' ' . $units[$pow];
}


// Helper to get all radacct tables
function getRadacctTables($conn) {
    $tables = [];
    $result = $conn->query("SHOW TABLES LIKE 'radacct%'");
    if ($result) {
        while ($row = $result->fetch_row()) {
            $tables[] = $row[0];
        }
    }
    // Fallback: if no tables found via SHOW TABLES, assume 'radacct' exists standardly
    if (empty($tables)) {
        error_log("NAS_AJAX: No radacct tables found via SHOW TABLES. Defaulting to 'radacct'.");
        $tables[] = 'radacct';
    } else {
         error_log("NAS_AJAX: Found tables: " . implode(", ", $tables));
    }
    return $tables;
}

// Helper to build UNION ALL SQL for radacct tables
function buildRadacctUnion($tables, $select_columns, $where_clause = "") {
    $parts = [];
    foreach ($tables as $table) {
        $parts[] = "SELECT $select_columns FROM $table $where_clause";
    }
    return implode(" UNION ALL ", $parts);
}

switch ($_POST['action']) {
    case 'get_nas_list':
        $sql = "SELECT id, nasname, shortname FROM sas_nas ORDER BY shortname ASC";
        $result = $conn->query($sql);
        $data = [];
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $data[] = $row;
            }
        }
        echo json_encode(['success' => true, 'data' => $data]);
        break;

    case 'get_nas_consumption':
        $nas_ip = isset($_POST['nas_ip']) ? $_POST['nas_ip'] : '';
        $start_date = isset($_POST['start_date']) ? $_POST['start_date'] : date('Y-m-d', strtotime('-30 days'));
        $end_date = isset($_POST['end_date']) ? $_POST['end_date'] : date('Y-m-d');

        // Ensure end_date includes the whole day
        $start_dt = $start_date . ' 00:00:00';
        $end_dt = $end_date . ' 23:59:59';

        $is_single_day = ($start_date === $end_date);
        $group_by = $is_single_day ? "HOUR(acctstarttime)" : "DATE(acctstarttime)";
        $select_col = $is_single_day ? "HOUR(acctstarttime) as report_key" : "DATE(acctstarttime) as report_key";

        $radacct_tables = getRadacctTables($conn);
        $union_query = "";
        $union_params = [];
        $union_types = "";

        // Filter preparation
        $nas_filter = "";
        if (!empty($nas_ip) && $nas_ip !== 'all') {
            $nas_filter = " AND nasipaddress = ?";
        }

        foreach ($radacct_tables as $table) {
            if ($union_query !== "") {
                $union_query .= " UNION ALL ";
            }
            // Use IFNULL for safety, though schema check passed
            $union_query .= "SELECT 
                                $select_col,
                                nasipaddress,
                                IFNULL(acctinputoctets, 0) as acctinputoctets,
                                IFNULL(acctoutputoctets, 0) as acctoutputoctets,
                                radacctid,
                                acctstarttime
                            FROM $table
                            WHERE acctstarttime >= ? AND acctstarttime <= ? $nas_filter";
            
            // Add params for this iteration
            $union_params[] = $start_dt;
            $union_params[] = $end_dt;
            $union_types .= "ss";

            if (!empty($nas_ip) && $nas_ip !== 'all') {
                $union_params[] = $nas_ip;
                $union_types .= "s";
            }
        }

        // Wrap union in aggregate query
        $final_sql = "SELECT 
                        report_key,
                        nasipaddress,
                        SUM(acctinputoctets) as total_upload,
                        SUM(acctoutputoctets) as total_download,
                        COUNT(radacctid) as session_count
                      FROM ($union_query) as combined_tables
                      GROUP BY report_key, nasipaddress
                      ORDER BY report_key ASC";

        $stmt = $conn->prepare($final_sql);
        
        $bind_params = array($union_types);
        for ($i = 0; $i < count($union_params); $i++) {
            $bind_params[] = &$union_params[$i];
        }
        if (count($union_params) > 0) {
            call_user_func_array(array($stmt, 'bind_param'), $bind_params);
        }
        
        $stmt->execute();
        $result = $stmt->get_result();
        
        $chart_data = array();
        $nas_breakdown = array();
        $total_ul = 0;
        $total_dl = 0;
        $total_sessions = 0;

        // Initialize Hourly Data if single day (00:00 to 23:00)
        if ($is_single_day) {
            for ($h = 0; $h < 24; $h++) {
                $hour_label = str_pad($h, 2, '0', STR_PAD_LEFT) . ':00';
                $chart_data[$hour_label] = array('upload' => 0, 'download' => 0);
            }
        }

        while ($row = $result->fetch_assoc()) {
            $key = $row['report_key'];
            if ($is_single_day) {
                $display_key = str_pad($key, 2, '0', STR_PAD_LEFT) . ':00';
            } else {
                $display_key = $key;
            }
            
            $nas = $row['nasipaddress'];
            $ul_raw = (float)($row['total_upload'] ?? 0);
            $dl_raw = (float)($row['total_download'] ?? 0);
            $sess_count = (int)($row['session_count'] ?? 0);

            if (!isset($chart_data[$display_key])) {
                $chart_data[$display_key] = array('upload' => 0, 'download' => 0);
            }
            $chart_data[$display_key]['upload'] += $ul_raw;
            $chart_data[$display_key]['download'] += $dl_raw;

            // NAS breakdown for comparison bar chart
            if (!isset($nas_breakdown[$nas])) {
                $nas_breakdown[$nas] = array('total' => 0);
            }
            $nas_breakdown[$nas]['total'] += ($ul_raw + $dl_raw);

            $total_ul += $ul_raw;
            $total_dl += $dl_raw;
            $total_sessions += $sess_count;
        }

        $labels = array();
        $upload_series = array();
        $download_series = array();
        $nas_labels = array();
        $nas_totals = array();

        foreach ($chart_data as $label => $vals) {
            $labels[] = $label;
            $upload_series[] = round($vals['upload'] / (1024 * 1024 * 1024), 2);
            $download_series[] = round($vals['download'] / (1024 * 1024 * 1024), 2);
        }

        foreach ($nas_breakdown as $nas => $vals) {
            $nas_labels[] = $nas;
            $nas_totals[] = round($vals['total'] / (1024 * 1024 * 1024), 2);
        }

        echo json_encode(array(
            'success' => true,
            'data' => array(
                'labels' => $labels,
                'nas_labels' => $nas_labels,
                'nas_totals' => $nas_totals,
                'datasets' => array(
                    array(
                        'label' => 'Upload (GB)',
                        'data' => $upload_series,
                        'backgroundColor' => 'rgba(75, 192, 192, 0.2)',
                        'borderColor' => 'rgba(75, 192, 192, 1)',
                        'borderWidth' => 2,
                        'fill' => true
                    ),
                    array(
                        'label' => 'Download (GB)',
                        'data' => $download_series,
                        'backgroundColor' => 'rgba(54, 162, 235, 0.2)',
                        'borderColor' => 'rgba(54, 162, 235, 1)',
                        'borderWidth' => 2,
                        'fill' => true
                    )
                ),
                'totals' => array(
                    'upload' => round($total_ul / (1024 * 1024 * 1024), 2),
                    'download' => round($total_dl / (1024 * 1024 * 1024), 2),
                    'sessions' => $total_sessions
                )
            )
        ));
        break;

    case 'get_detailed_nas_logs':
        $nas_ip = isset($_POST['nas_ip']) ? $_POST['nas_ip'] : '';
        $start_date = isset($_POST['start_date']) ? $_POST['start_date'] : date('Y-m-d', strtotime('-30 days'));
        $end_date = isset($_POST['end_date']) ? $_POST['end_date'] : date('Y-m-d');
        $limit = isset($_POST['limit']) ? (int)$_POST['limit'] : 10;
        $offset = isset($_POST['offset']) ? (int)$_POST['offset'] : 0;
        $search = isset($_POST['search']) ? $_POST['search'] : '';

        $start_dt = $start_date . ' 00:00:00';
        $end_dt = $end_date . ' 23:59:59';

        $radacct_tables = getRadacctTables($conn);
        $nas_filter = "";
        
        $params_template = [$start_dt, $end_dt];
        $types_template = 'ss';

        if (!empty($nas_ip) && $nas_ip !== 'all') {
            $nas_filter = " AND nasipaddress = ?";
            $params_template[] = $nas_ip;
            $types_template .= 's';
        }

        $search_filter = "";
        if (!empty($search)) {
            $search_filter = " AND (username LIKE ? OR nasipaddress LIKE ?)";
            $search_param = "%$search%";
            $params_template[] = $search_param;
            $params_template[] = $search_param;
            $types_template .= 'ss';
        }

        // --- 1. COUNT QUERY ---
        $union_count_queries = [];
        $union_count_params = [];
        $union_count_types = "";

        foreach($radacct_tables as $table) {
             // We need COUNT(DISTINCT username) across ALL tables.
             $union_count_queries[] = "SELECT username FROM $table WHERE acctstarttime >= ? AND acctstarttime <= ? $nas_filter $search_filter";
             
             foreach($params_template as $p) $union_count_params[] = $p;
             $union_count_types .= $types_template;
        }

        $union_count_sql = implode(" UNION ", $union_count_queries); // UNION distincts duplicates
        $final_count_sql = "SELECT COUNT(*) as total FROM ($union_count_sql) as distinct_users";

        $count_stmt = $conn->prepare($final_count_sql);
        $count_bind_params = array($union_count_types);
        for ($i = 0; $i < count($union_count_params); $i++) {
            $count_bind_params[] = &$union_count_params[$i];
        }
        if (count($union_count_params) > 0) {
             call_user_func_array(array($count_stmt, 'bind_param'), $count_bind_params);
        }
        $count_stmt->execute();
        $total_records = $count_stmt->get_result()->fetch_assoc()['total'];


        // --- 2. DATA QUERY ---
        // Need to aggregate across tables first
        $union_data_queries = [];
        $union_data_params = [];
        $union_data_types = "";

        foreach($radacct_tables as $table) {
             $union_data_queries[] = "SELECT 
                                        username, 
                                        nasipaddress, 
                                        radacctid, 
                                        acctinputoctets, 
                                        acctoutputoctets,
                                        acctstarttime
                                      FROM $table 
                                      WHERE acctstarttime >= ? AND acctstarttime <= ? $nas_filter $search_filter";
             
             foreach($params_template as $p) $union_data_params[] = $p;
             $union_data_types .= $types_template;
        }

        $union_data_sql = implode(" UNION ALL ", $union_data_queries);
        
        $final_data_sql = "SELECT 
                            t.username, 
                            MAX(t.nasipaddress) as last_nas, 
                            COUNT(t.radacctid) as session_count, 
                            SUM(t.acctinputoctets) as total_upload, 
                            SUM(t.acctoutputoctets) as total_download,
                            MAX(t.acctstarttime) as last_active,
                            u.firstname
                        FROM ($union_data_sql) t
                        LEFT JOIN sas_users u ON t.username = u.username
                        GROUP BY t.username, u.firstname
                        ORDER BY last_active DESC
                        LIMIT ? OFFSET ?";

        $union_data_params[] = $limit;
        $union_data_params[] = $offset;
        $union_data_types .= "ii";

        $stmt = $conn->prepare($final_data_sql);
        $data_bind_params = array($union_data_types);
        for ($i = 0; $i < count($union_data_params); $i++) {
            $data_bind_params[] = &$union_data_params[$i];
        }
        if (count($union_data_params) > 0) {
            call_user_func_array(array($stmt, 'bind_param'), $data_bind_params);
        }
        $stmt->execute();
        $result = $stmt->get_result();
        $users = array();

        while ($row = $result->fetch_assoc()) {
            $row['upload_readable'] = formatBytes($row['total_upload']);
            $row['download_readable'] = formatBytes($row['total_download']);
            $users[] = $row;
        }

        echo json_encode(array('success' => true, 'data' => $users, 'total' => $total_records));
        break;

    case 'get_user_sessions':
        $username = isset($_POST['username']) ? $_POST['username'] : '';
        $nas_ip = isset($_POST['nas_ip']) ? $_POST['nas_ip'] : '';
        $start_date = isset($_POST['start_date']) ? $_POST['start_date'] : date('Y-m-d', strtotime('-30 days'));
        $end_date = isset($_POST['end_date']) ? $_POST['end_date'] : date('Y-m-d');

        $start_dt = $start_date . ' 00:00:00';
        $end_dt = $end_date . ' 23:59:59';

        $radacct_tables = getRadacctTables($conn);
        $union_queries = [];
        $union_params = [];
        $union_types = "";
        
        $params_template = [$username, $start_dt, $end_dt];
        $types_template = 'sss';
        
        if (!empty($nas_ip) && $nas_ip !== 'all') {
            $nas_filter = " AND nasipaddress = ?";
            $params_template[] = $nas_ip;
            $types_template .= 's';
        } else {
             $nas_filter = "";
        }

        foreach($radacct_tables as $table) {
             $union_queries[] = "SELECT radacctid, nasipaddress, acctstarttime, acctstoptime, acctsessiontime, acctinputoctets, acctoutputoctets, acctterminatecause, framedipaddress
                                 FROM $table
                                 WHERE username = ? AND acctstarttime >= ? AND acctstarttime <= ? $nas_filter";
             
             foreach($params_template as $p) $union_params[] = $p;
             $union_types .= $types_template;
        }

        $union_sql = implode(" UNION ALL ", $union_queries) . " ORDER BY acctstarttime DESC";

        $stmt = $conn->prepare($union_sql);
        $bind_params = array($union_types);
        for ($i = 0; $i < count($union_params); $i++) {
            $bind_params[] = &$union_params[$i];
        }
        if (count($union_params) > 0) {
            call_user_func_array(array($stmt, 'bind_param'), $bind_params);
        }
        $stmt->execute();
        $result = $stmt->get_result();
        
        $sessions = array();

        $translations = array(
            'User-Request' => 'طلب المستخدم', 'Lost-Carrier' => 'فقدان الإشارة', 'Lost-Service' => 'فقدان الخدمة',
            'Idle-Timeout' => 'انتهاء وقت الخمول', 'Session-Timeout' => 'انتهاء وقت الجلسة', 'Admin-Reset' => 'إعادة تعيين المسؤول',
            'Admin-Reboot' => 'إعادة تشغيل النظام', 'NAS-Error' => 'خطأ في NAS', 'NAS-Request' => 'طلب من NAS',
            'Port-Error' => 'خطأ في المنفذ', 'Service-Unavailable' => 'الخدمة غير متوفرة', 'User-Error' => 'خطأ مستخدم', 'Host-Request' => 'طلب المضيف'
        );

        while ($row = $result->fetch_assoc()) {
            $row['upload_readable'] = formatBytes($row['acctinputoctets']);
            $row['download_readable'] = formatBytes($row['acctoutputoctets']);
            $cause = $row['acctterminatecause'] ?? '';
            $row['translated_cause'] = isset($translations[$cause]) ? $translations[$cause] : $cause;
            $sessions[] = $row;
        }

        echo json_encode(array('success' => true, 'data' => $sessions));
        break;

    case 'delete_nas_sessions':
        set_time_limit(0); // منع انقطاع السكريبت عند حذف كميات كبيرة
        $type = isset($_POST['delete_type']) ? $_POST['delete_type'] : '';
        $id = isset($_POST['id']) ? $_POST['id'] : '';
        $usernames = isset($_POST['usernames']) ? $_POST['usernames'] : array();
        $start_date = isset($_POST['start_date']) ? $_POST['start_date'] : '';
        $end_date = isset($_POST['end_date']) ? $_POST['end_date'] : '';

        $radacct_tables = getRadacctTables($conn);
        $success = false;
        $total_deleted = 0;

        if ($type === 'single') {
            foreach($radacct_tables as $table) {
                $stmt = $conn->prepare("DELETE FROM $table WHERE radacctid = ?");
                $stmt->bind_param('i', $id);
                if ($stmt->execute()) {
                    $total_deleted += $stmt->affected_rows;
                    if ($stmt->affected_rows > 0) $success = true;
                }
            }
        } elseif ($type === 'date_range_global') {
            $start_dt = $start_date . ' 00:00:00';
            $end_dt = $end_date . ' 23:59:59';
            
            foreach($radacct_tables as $table) {
                $sql = "DELETE FROM $table WHERE acctstarttime >= ? AND acctstarttime <= ?";
                $stmt = $conn->prepare($sql);
                $stmt->bind_param('ss', $start_dt, $end_dt);
                if ($stmt->execute()) {
                    $total_deleted += $stmt->affected_rows;
                    $success = true; 
                }
            }
        } elseif (($type === 'user_all' || $type === 'bulk') && !empty($usernames)) {
            $start_dt = $start_date . ' 00:00:00';
            $end_dt = $end_date . ' 23:59:59';
            
            $placeholders = implode(',', array_fill(0, count($usernames), '?'));
            $types = str_repeat('s', count($usernames)) . 'ss';
            $params = array_merge($usernames, array($start_dt, $end_dt));

            foreach($radacct_tables as $table) {
                $sql = "DELETE FROM $table WHERE username IN ($placeholders) AND acctstarttime >= ? AND acctstarttime <= ?";
                $stmt = $conn->prepare($sql);
                
                // Binding params
                $bind_names = array($types);
                for ($i=0; $i<count($params); $i++) {
                    $bind_name = 'p' . $i;
                    $$bind_name = $params[$i];
                    $bind_names[] = &$$bind_name;
                }
                call_user_func_array(array($stmt, 'bind_param'), $bind_names);

                if ($stmt->execute()) {
                    $total_deleted += $stmt->affected_rows;
                    $success = true;
                }
            }
        } else {
            echo json_encode(array('success' => false, 'message' => 'Invalid delete request'));
            exit;
        }

        $msg = $success ? "تم حذف $total_deleted جلسة بنجاح" : 'فشل الحذف أو لا توجد بيانات للحذف';
        echo json_encode(array('success' => $success, 'message' => $msg, 'deleted_count' => $total_deleted));
        break;

    case 'optimize_database':
        set_time_limit(0);
        $radacct_tables = getRadacctTables($conn);
        $results = array();
        
        foreach($radacct_tables as $table) {
            $sql = "OPTIMIZE TABLE $table";
            if ($res = $conn->query($sql)) {
                $status = $res->fetch_assoc();
                $results[] = [
                    'table' => $table,
                    'status' => $status['Msg_text'] ?? 'Success'
                ];
            }
        }
        
        echo json_encode(array(
            'success' => !empty($results),
            'message' => 'تم تحسين ' . count($results) . ' جداول بنجاح.',
            'details' => $results
        ));
        break;

    case 'analyze_database':
        set_time_limit(0);
        $radacct_tables = getRadacctTables($conn);
        $optimized = array();
        foreach($radacct_tables as $table) {
            if ($conn->query("ANALYZE TABLE $table")) {
                $optimized[] = $table;
            }
        }
        echo json_encode([
            'success' => !empty($optimized),
            'message' => 'تم تحديث إحصائيات ' . count($optimized) . ' جداول بنجاح (Analyze).'
        ]);
        break;

    case 'check_database':
        set_time_limit(0);
        $radacct_tables = getRadacctTables($conn);
        $issues = array();
        foreach($radacct_tables as $table) {
            $res = $conn->query("CHECK TABLE $table");
            while($row = $res->fetch_assoc()) {
                if($row['Msg_type'] === 'error' || $row['Msg_type'] === 'warning') {
                    $issues[] = $table . ": " . $row['Msg_text'];
                }
            }
        }
        echo json_encode([
            'success' => true,
            'message' => empty($issues) ? 'جميع الجداول سليمة لا توجد أخطاء.' : 'تم العثور على ملاحظات.',
            'issues' => $issues
        ]);
        break;

    case 'fix_database_collation':
        set_time_limit(0);
        $radacct_tables = getRadacctTables($conn);
        $fixed = array();
        foreach($radacct_tables as $table) {
            // توحيد الترميز لبيئة Linux/Ubuntu 18
            $sql = "ALTER TABLE $table CONVERT TO CHARACTER SET utf8 COLLATE utf8_unicode_ci";
            if ($conn->query($sql)) {
                $fixed[] = $table;
            }
        }
        echo json_encode([
            'success' => !empty($fixed),
            'message' => 'تم توحيد ترميز ' . count($fixed) . ' جداول إلى utf8_unicode_ci بنجاح.'
        ]);
        break;

    case 'get_database_health':
        $radacct_tables = getRadacctTables($conn);
        $health = array();
        foreach($radacct_tables as $table) {
            $sql = "SHOW TABLE STATUS LIKE '$table'";
            $res = $conn->query($sql);
            if ($row = $res->fetch_assoc()) {
                $health[] = [
                    'name' => $row['Name'],
                    'size' => round(($row['Data_length'] + $row['Index_length']) / (1024 * 1024), 2),
                    'rows' => $row['Rows'],
                    'fragmentation' => round($row['Data_free'] / (1024 * 1024), 2),
                    'collation' => $row['Collation']
                ];
            }
        }
        echo json_encode(['success' => true, 'data' => $health]);
        break;

    case 'get_active_sessions':
        $nas_ip = isset($_POST['nas_ip']) ? $_POST['nas_ip'] : '';
        
        $params = array();
        $types = '';
        $nas_filter = "";
        
        if (!empty($nas_ip) && $nas_ip !== 'all') {
            $nas_filter = " AND r.nasipaddress = ?";
            $params[] = $nas_ip;
            $types .= 's';
        }
        
        // Optimizations:
        // 1. Only check the main 'radacct' table (current year), ignore archives.
        // 2. Limit to sessions started in the last 7 days to use index and avoid full scan.
        $radacct_tables = ['radacct']; 
        
        $union_queries = [];
        $union_params = [];
        $union_types = "";

        // Optimized: Select directly with LEFT JOIN on sas_users
        // Also handling potential '0000-00-00' dates for stoptime
        $union_queries = [];
        foreach ($radacct_tables as $table) {
            $union_queries[] = "SELECT 
                                    r.radacctid,
                                    r.username,
                                    r.nasipaddress,
                                    r.framedipaddress,
                                    r.acctstarttime,
                                    r.acctinputoctets,
                                    r.acctoutputoctets,
                                    r.acctsessiontime,
                                    u.firstname
                                FROM $table r
                                LEFT JOIN sas_users u ON r.username = u.username
                                WHERE (r.acctstoptime IS NULL OR r.acctstoptime = '0000-00-00 00:00:00')
                                AND r.acctstarttime >= DATE_SUB(NOW(), INTERVAL 7 DAY)
                                $nas_filter";
        }
        
        $final_sql = implode(" UNION ALL ", $union_queries) . " ORDER BY acctstarttime DESC";

        $stmt = $conn->prepare($final_sql);
        if (!empty($union_params)) {
             $bind_params = array($union_types);
             for ($i = 0; $i < count($union_params); $i++) {
                 $bind_params[] = &$union_params[$i];
             }
             call_user_func_array(array($stmt, 'bind_param'), $bind_params);
        }
        
        $stmt->execute();
        $result = $stmt->get_result();
        
        $sessions = array();
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $row['upload_readable'] = formatBytes($row['acctinputoctets']);
                $row['download_readable'] = formatBytes($row['acctoutputoctets']);
                $row['duration'] = gmdate("H:i:s", (int)$row['acctsessiontime']);
                $sessions[] = $row;
            }
        }
        
        echo json_encode(array('success' => true, 'data' => $sessions, 'count' => count($sessions)));
        break;

    case 'get_auto_delete_settings':
        $config_file = __DIR__ . '/../includes/nas_cleanup_config.json';
        if (file_exists($config_file)) {
            $config = json_decode(file_get_contents($config_file), true);
        } else {
            $config = ['enabled' => false, 'retention_months' => 3];
        }
        echo json_encode(['success' => true, 'data' => $config]);
        break;

    case 'save_auto_delete_settings':
        $enabled = isset($_POST['enabled']) && $_POST['enabled'] === 'true';
        $retention_months = isset($_POST['retention_months']) ? (int)$_POST['retention_months'] : 3;
        
        $config = ['enabled' => $enabled, 'retention_months' => $retention_months];
        $config_file = __DIR__ . '/../includes/nas_cleanup_config.json';
        
        if (file_put_contents($config_file, json_encode($config, JSON_PRETTY_PRINT))) {
            // إضافة/حذف Cron تلقائياً باستخدام sudo (مثل user_ajax.php)
            $action = $enabled ? 'add' : 'remove';
            $script_path = __DIR__ . '/../cron_manager.php';
            
            // استخدام مسار PHP للنظام
            $php_bin = '/usr/bin/php'; 
            if (!file_exists($php_bin) && file_exists('/usr/local/bin/php')) {
                $php_bin = '/usr/local/bin/php';
            }
            
            // تنفيذ الأمر
            $command = "sudo $php_bin $script_path manage nas_cleanup $action";
            $output = shell_exec($command);
            $cron_result = json_decode($output, true) ?? ['success' => false, 'message' => 'Raw output: ' . $output];
            
            echo json_encode([
                'success' => true, 
                'message' => 'تم حفظ الإعدادات وتحديث Cron تلقائياً',
                'cron_status' => $cron_result
            ]);
        } else {
            echo json_encode(['success' => false, 'message' => 'فشل حفظ ملف الإعدادات']);
        }
        break;

    case 'disconnect_session':
        $radacctid = isset($_POST['radacctid']) ? (int)$_POST['radacctid'] : 0;
        $nas_ip = isset($_POST['nas_ip']) ? $_POST['nas_ip'] : '';
        $username = isset($_POST['username']) ? $_POST['username'] : '';
        
        if ($radacctid <= 0) {
            echo json_encode(array('success' => false, 'message' => 'معرف الجلسة غير صالح'));
            exit;
        }
        
        // Update the session to mark it as stopped
        $sql = "UPDATE radacct SET acctstoptime = NOW(), acctterminatecause = 'Admin-Reset' WHERE radacctid = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('i', $radacctid);
        $success = $stmt->execute();
        
        // TODO: For actual disconnect, you might need to send CoA/Disconnect to NAS
        // This requires RADIUS protocol implementation which is beyond simple SQL
        
        echo json_encode(array('success' => $success, 'message' => $success ? 'تم قطع الجلسة بنجاح' : 'فشل قطع الجلسة'));
        break;

    default:
        echo json_encode(array('success' => false, 'message' => 'Unknown action'));
        break;
}
