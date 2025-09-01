<?php

function require_login($redirect_url = null) {
    if (empty($_SESSION['user_id'])) {
        $target = $redirect_url ?: (BASE_URL . '/auth/login');
        header("Location: $target");
        exit;
    }
}


function require_capability($capability) {
    if (!current_user_can($capability)) {
        require __DIR__ . '/../pages/errors/no-access.php';
        exit;
    }
}

function get_total_count($conn, $table, $where_sql = '', $params = []) {
    $stmt = $conn->prepare("SELECT COUNT(*) FROM {$table} {$where_sql}");
    $stmt->execute($params);
    return $stmt->fetchColumn();
}

function get_pagination_info($total, $limit = 10) {
    $page = isset($_GET['page']) ? max((int)$_GET['page'], 1) : 1;
    $total_pages = ceil($total / $limit);
    $offset = ($page - 1) * $limit;

    return [
        'page' => $page,
        'total_pages' => $total_pages,
        'offset' => $offset,
        'limit' => $limit
    ];
}

function render_pagination($total_pages, $current_page, $extra_params = []) {
    if ($total_pages <= 1) return '';

    $html = '<nav><ul class="pagination">';
    $query = $_GET;

    foreach ($extra_params as $key => $val) $query[$key] = $val;

    for ($i = 1; $i <= $total_pages; $i++) {
        $query['page'] = $i;
        $url = '?' . http_build_query($query);
        $active = ($i == $current_page) ? 'active' : '';
        $html .= "<li class='page-item {$active}'><a class='page-link' href='{$url}'>{$i}</a></li>";
    }

    $html .= '</ul></nav>';
    return $html;
}

function sort_link($label, $field, $current_sort, $current_direction) {
    $is_active = $current_sort === $field;
    $new_direction = ($is_active && $current_direction === 'ASC') ? 'DESC' : 'ASC';
    $arrow = '';

    if ($is_active) {
        $arrow = $current_direction === 'ASC' ? ' ▲' : ' ▼';
    }

    $url = "?sort={$field}&direction={$new_direction}";
    if (!empty($_GET['search'])) $url .= '&search=' . urlencode($_GET['search']);

    $class = $is_active ? 'text-warning' : 'text-white';

    return "<a href='{$url}' class='{$class}'>{$label}{$arrow}</a>";
}


function get_us_states_and_canadian_provinces() {
    return [
        'AL' => 'Alabama',
        'AK' => 'Alaska',
        'AZ' => 'Arizona',
        'AR' => 'Arkansas',
        'CA' => 'California',
        'CO' => 'Colorado',
        'CT' => 'Connecticut',
        'DE' => 'Delaware',
        'FL' => 'Florida',
        'GA' => 'Georgia',
        'HI' => 'Hawaii',
        'ID' => 'Idaho',
        'IL' => 'Illinois',
        'IN' => 'Indiana',
        'IA' => 'Iowa',
        'KS' => 'Kansas',
        'KY' => 'Kentucky',
        'LA' => 'Louisiana',
        'ME' => 'Maine',
        'MD' => 'Maryland',
        'MA' => 'Massachusetts',
        'MI' => 'Michigan',
        'MN' => 'Minnesota',
        'MS' => 'Mississippi',
        'MO' => 'Missouri',
        'MT' => 'Montana',
        'NE' => 'Nebraska',
        'NV' => 'Nevada',
        'NH' => 'New Hampshire',
        'NJ' => 'New Jersey',
        'NM' => 'New Mexico',
        'NY' => 'New York',
        'NC' => 'North Carolina',
        'ND' => 'North Dakota',
        'OH' => 'Ohio',
        'OK' => 'Oklahoma',
        'OR' => 'Oregon',
        'PA' => 'Pennsylvania',
        'RI' => 'Rhode Island',
        'SC' => 'South Carolina',
        'SD' => 'South Dakota',
        'TN' => 'Tennessee',
        'TX' => 'Texas',
        'UT' => 'Utah',
        'VT' => 'Vermont',
        'VA' => 'Virginia',
        'WA' => 'Washington',
        'WV' => 'West Virginia',
        'WI' => 'Wisconsin',
        'WY' => 'Wyoming',
        'AB' => 'Alberta',
        'BC' => 'British Columbia',
        'MB' => 'Manitoba',
        'NB' => 'New Brunswick',
        'NL' => 'Newfoundland and Labrador',
        'NS' => 'Nova Scotia',
        'NT' => 'Northwest Territories',
        'NU' => 'Nunavut',
        'ON' => 'Ontario',
        'PE' => 'Prince Edward Island',
        'QC' => 'Quebec',
        'SK' => 'Saskatchewan',
        'YT' => 'Yukon',
    ];
}

function get_us_states() {
    return [
        'AL' => 'Alabama',
        'AK' => 'Alaska',
        'AZ' => 'Arizona',
        'AR' => 'Arkansas',
        'CA' => 'California',
        'CO' => 'Colorado',
        'CT' => 'Connecticut',
        'DE' => 'Delaware',
        'FL' => 'Florida',
        'GA' => 'Georgia',
        'HI' => 'Hawaii',
        'ID' => 'Idaho',
        'IL' => 'Illinois',
        'IN' => 'Indiana',
        'IA' => 'Iowa',
        'KS' => 'Kansas',
        'KY' => 'Kentucky',
        'LA' => 'Louisiana',
        'ME' => 'Maine',
        'MD' => 'Maryland',
        'MA' => 'Massachusetts',
        'MI' => 'Michigan',
        'MN' => 'Minnesota',
        'MS' => 'Mississippi',
        'MO' => 'Missouri',
        'MT' => 'Montana',
        'NE' => 'Nebraska',
        'NV' => 'Nevada',
        'NH' => 'New Hampshire',
        'NJ' => 'New Jersey',
        'NM' => 'New Mexico',
        'NY' => 'New York',
        'NC' => 'North Carolina',
        'ND' => 'North Dakota',
        'OH' => 'Ohio',
        'OK' => 'Oklahoma',
        'OR' => 'Oregon',
        'PA' => 'Pennsylvania',
        'RI' => 'Rhode Island',
        'SC' => 'South Carolina',
        'SD' => 'South Dakota',
        'TN' => 'Tennessee',
        'TX' => 'Texas',
        'UT' => 'Utah',
        'VT' => 'Vermont',
        'VA' => 'Virginia',
        'WA' => 'Washington',
        'WV' => 'West Virginia',
        'WI' => 'Wisconsin',
        'WY' => 'Wyoming',
    ];
}

function get_canadian_provinces() {
    return [
        'AB' => 'Alberta',
        'BC' => 'British Columbia',
        'MB' => 'Manitoba',
        'NB' => 'New Brunswick',
        'NL' => 'Newfoundland and Labrador',
        'NS' => 'Nova Scotia',
        'NT' => 'Northwest Territories',
        'NU' => 'Nunavut',
        'ON' => 'Ontario',
        'PE' => 'Prince Edward Island',
        'QC' => 'Quebec',
        'SK' => 'Saskatchewan',
        'YT' => 'Yukon',
    ];
}
