<?php
/**
 * Plugin Name: UA Report Builder
 * Plugin URI: https://github.com/portallcomua/UA-Report-Builder
 * Description: Visual report builder for UA Project Manager with form/table views, safe project editing and print-ready reports.
 * Version: 1.1.0
 * Author: UAServer
 * Author URI: https://uaserver.pp.ua/
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Text Domain: ua-report-builder
 * Update URI: https://github.com/portallcomua/UA-Report-Builder
 */

if (!defined('ABSPATH')) { exit; }

define('UARB_VERSION', '1.1.0');
define('UARB_FILE', __FILE__);
define('UARB_PATH', plugin_dir_path(__FILE__));

final class UA_Report_Builder {
    const DB_VERSION = '1.1.0';
    const TABLE_SUFFIX = 'uarb_reports';

    private static $instance = null;
    private $notice = '';

    public static function instance() {
        if (self::$instance === null) { self::$instance = new self(); }
        return self::$instance;
    }

    private function __construct() {
        register_activation_hook(UARB_FILE, array($this, 'activate'));
        add_action('admin_menu', array($this, 'admin_menu'), 99);
        add_action('admin_post_uarb_save_report', array($this, 'save_report'));
        add_action('admin_post_uarb_delete_report', array($this, 'delete_report'));
        add_action('admin_post_uarb_update_project', array($this, 'update_project'));
        add_action('admin_notices', array($this, 'dependency_notice'));
    }

    private function table() {
        global $wpdb;
        return $wpdb->prefix . self::TABLE_SUFFIX;
    }

    public function activate() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table = $this->table();
        $charset = $wpdb->get_charset_collate();
        dbDelta("CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            title varchar(190) NOT NULL,
            source varchar(30) NOT NULL DEFAULT 'projects',
            fields longtext NOT NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY source (source)
        ) {$charset};");
        update_option('uarb_db_version', self::DB_VERSION, false);
    }

    private function uapm_ready() {
        return class_exists('UAPM_Projects') && defined('UAPM_VERSION');
    }

    private function can_manage() {
        return current_user_can('manage_options') ||
            current_user_can('manage_woocommerce') ||
            current_user_can('edit_others_posts') ||
            current_user_can('uapm_manage_projects') ||
            current_user_can('uapm_manage_payments');
    }

    private function menu_capability() {
        foreach (array('manage_options','manage_woocommerce','edit_others_posts','uapm_manage_projects','uapm_manage_payments') as $cap) {
            if (current_user_can($cap)) { return $cap; }
        }
        return 'manage_options';
    }

    public function admin_menu() {
        if (!$this->can_manage()) { return; }
        // Independent top-level menu: never register inside UA Project Manager.
        add_menu_page(
            'UA Report Builder',
            'UA Report Builder',
            $this->menu_capability(),
            'ua-report-builder',
            array($this, 'render'),
            'dashicons-chart-bar',
            58
        );
    }

    private function available_sources() {
        $sources = array(
            'projects' => 'UAPM: Проєкти',
            'payments' => 'UAPM: Платежі',
            'posts' => 'WordPress: Записи',
            'pages' => 'WordPress: Сторінки',
            'media' => 'WordPress: Медіафайли',
            'users' => 'WordPress: Користувачі',
            'comments' => 'WordPress: Коментарі'
        );
        if (!$this->uapm_ready()) {
            unset($sources['projects'], $sources['payments']);
        }
        if (!function_exists('wc_get_orders') || !class_exists('WooCommerce')) {
            // Keep WooCommerce adapters hidden until WooCommerce is active.
        } else {
            $sources['wc_orders'] = 'WooCommerce: Замовлення';
            $sources['wc_products'] = 'WooCommerce: Товари';
        }
        if (post_type_exists('hp_listing')) {
            $sources['hp_listings'] = 'HivePress: Оголошення';
        }
        $excluded = array('post','page','attachment','hp_listing','product','shop_order','shop_coupon');
        foreach (get_post_types(array('public'=>true), 'objects') as $type) {
            if (in_array($type->name, $excluded, true)) { continue; }
            $sources['cpt_' . sanitize_key($type->name)] = 'WordPress: ' . $type->labels->name;
        }
        return $sources;
    }

    public function dependency_notice() {
        if (!$this->can_manage() || $this->uapm_ready() || !isset($_GET['page']) || sanitize_key($_GET['page']) !== 'ua-report-builder') { return; }
        echo '<div class="notice notice-info"><p><strong>UA Report Builder:</strong> UAPM не активний. Джерела WordPress, WooCommerce та HivePress працюють автономно; джерела UAPM тимчасово недоступні.</p></div>';
    }

    private function fields($source) {
        if ($source === 'payments') {
            return array(
                'id' => 'ID платежу', 'project_name' => 'Проєкт', 'customer_email' => 'Email клієнта',
                'amount' => 'Сума рахунку', 'received_amount' => 'Отримано', 'currency' => 'Валюта',
                'payment_status' => 'Статус платежу', 'activation_status' => 'Статус активації',
                'payment_method' => 'Спосіб оплати', 'paid_at' => 'Дата оплати', 'created_at' => 'Створено'
            );
        }
        if ($source === 'hp_listings') { return array('id'=>'ID оголошення','title'=>'Назва','content'=>'Опис','excerpt'=>'Короткий опис','status'=>'Статус','author'=>'Автор','date'=>'Дата створення','modified'=>'Дата зміни','permalink'=>'Посилання','terms'=>'Категорії / таксономії','hp_attributes'=>'Атрибути HivePress','custom_fields'=>'Додаткові поля'); }
        if ($source === 'wc_orders') {
            return array('id'=>'ID замовлення','number'=>'Номер','status'=>'Статус','total'=>'Сума','currency'=>'Валюта','date_created'=>'Дата створення','date_paid'=>'Дата оплати','customer_id'=>'ID клієнта','billing_email'=>'Email покупця','billing_name'=>'Покупець','payment_method'=>'Метод оплати','transaction_id'=>'ID транзакції','items'=>'Товари');
        }
        if ($source === 'wc_products') {
            return array('id'=>'ID товару','name'=>'Назва','sku'=>'Артикул','type'=>'Тип товару','status'=>'Статус','price'=>'Ціна','regular_price'=>'Звичайна ціна','sale_price'=>'Акційна ціна','stock_status'=>'Наявність','stock_quantity'=>'Кількість на складі','date_created'=>'Дата створення','permalink'=>'Посилання');
        }
        if ($source === 'users') {
            return array('id'=>'ID користувача','display_name'=>'Ім’я','user_login'=>'Логін','user_email'=>'Email','roles'=>'Ролі','user_registered'=>'Дата реєстрації','posts_count'=>'Кількість записів');
        }
        if ($source === 'comments') {
            return array('id'=>'ID коментаря','post_title'=>'Запис','author'=>'Автор','author_email'=>'Email автора','content'=>'Текст','approved'=>'Статус','date'=>'Дата','type'=>'Тип');
        }
        if (in_array($source, array('projects'), true)) {
            return array(
                'id' => 'ID (тільки читання)', 'name' => 'Назва проєкту', 'description' => 'Опис',
                'version' => 'Версія', 'author' => 'Автор', 'website_url' => 'Сайт',
                'documentation_url' => 'Документація', 'github_repository' => 'GitHub репозиторій',
                'github_branch' => 'GitHub гілка', 'logo_url' => 'URL логотипа',
                'slug' => 'Slug (тільки читання)', 'project_key' => 'Project key (тільки читання)',
                'project_type' => 'Тип (тільки читання)', 'status' => 'Статус (тільки читання)',
                'created_at' => 'Створено', 'updated_at' => 'Оновлено'
            );
        }
        return array(
            'id'=>'ID','title'=>'Заголовок','content'=>'Вміст','excerpt'=>'Короткий опис',
            'status'=>'Статус','type'=>'Тип','author'=>'Автор','slug'=>'Slug',
            'date'=>'Дата публікації','modified'=>'Дата зміни','permalink'=>'Посилання',
            'comment_count'=>'Кількість коментарів','terms'=>'Категорії / таксономії','custom_fields'=>'Додаткові поля (публічні meta)'
        );
    }

    private function editable_project_fields() {
        return array('name','description','version','author','website_url','documentation_url','github_repository','github_branch','logo_url');
    }

    private function reports() {
        global $wpdb;
        return $wpdb->get_results("SELECT * FROM " . $this->table() . " ORDER BY updated_at DESC", ARRAY_A);
    }

    private function report($id) {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM " . $this->table() . " WHERE id = %d", absint($id)), ARRAY_A);
    }

    public function save_report() {
        if (!$this->can_manage()) { wp_die('Недостатньо прав.'); }
        check_admin_referer('uarb_save_report');
        global $wpdb;
        $id = absint($_POST['report_id'] ?? 0);
        $title = sanitize_text_field(wp_unslash($_POST['title'] ?? ''));
        $source = sanitize_key(wp_unslash($_POST['source'] ?? 'projects'));
        $available_sources = array_keys($this->available_sources());
        if (!in_array($source, $available_sources, true)) { $source = 'posts'; }
        $allowed = array_keys($this->fields($source));
        $selected = array_map('sanitize_key', (array) ($_POST['fields'] ?? array()));
        $selected = array_values(array_unique(array_intersect($selected, $allowed)));
        if (!$title || !$selected) {
            wp_safe_redirect(add_query_arg(array('page'=>'ua-report-builder','message'=>'missing'), admin_url('admin.php'))); exit;
        }
        $record = array('title'=>$title, 'source'=>$source, 'fields'=>wp_json_encode($selected), 'updated_at'=>current_time('mysql'));
        if ($id) {
            $wpdb->update($this->table(), $record, array('id'=>$id), array('%s','%s','%s','%s'), array('%d'));
        } else {
            $record['created_at'] = current_time('mysql');
            $wpdb->insert($this->table(), $record, array('%s','%s','%s','%s','%s'));
        }
        wp_safe_redirect(add_query_arg(array('page'=>'ua-report-builder','message'=>'saved'), admin_url('admin.php'))); exit;
    }

    public function delete_report() {
        if (!$this->can_manage()) { wp_die('Недостатньо прав.'); }
        check_admin_referer('uarb_delete_report');
        global $wpdb;
        $wpdb->delete($this->table(), array('id'=>absint($_GET['id'] ?? 0)), array('%d'));
        wp_safe_redirect(add_query_arg(array('page'=>'ua-report-builder','message'=>'deleted'), admin_url('admin.php'))); exit;
    }

    public function update_project() {
        if (!$this->can_manage() || !$this->uapm_ready()) { wp_die('Редагування недоступне.'); }
        check_admin_referer('uarb_update_project');
        $id = absint($_POST['project_id'] ?? 0);
        $project = UAPM_Projects::get($id);
        if (!$project) { wp_die('Проєкт не знайдено.'); }
        $allowed = $this->editable_project_fields();
        $data = array();
        foreach ($allowed as $key) {
            $data[$key] = isset($_POST[$key]) ? wp_unslash($_POST[$key]) : (string) $project->$key;
        }
        // Immutable identity, keys, project type, status and all payment/Freemius values are never accepted from the request.
        $data['slug'] = (string) $project->slug;
        $data['project_key'] = (string) $project->project_key;
        $data['project_type'] = (string) $project->project_type;
        $data['status'] = (string) $project->status;
        $result = UAPM_Projects::update($id, $data);
        if (is_wp_error($result)) {
            wp_safe_redirect(add_query_arg(array('page'=>'ua-report-builder','report'=>absint($_POST['report_id'] ?? 0),'message'=>'update_error'), admin_url('admin.php'))); exit;
        }
        wp_safe_redirect(add_query_arg(array('page'=>'ua-report-builder','report'=>absint($_POST['report_id'] ?? 0),'message'=>'updated'), admin_url('admin.php'))); exit;
    }

    private function rows($report) {
        global $wpdb;
        $source = $report['source'];
        if ($source === 'payments') {
            if (!$this->uapm_ready()) { return array(); }
            $payments = $wpdb->prefix . 'uapm_payments';
            $projects = $wpdb->prefix . 'uapm_projects';
            $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($payments)));
            if ($exists !== $payments) { return array(); }
            return $wpdb->get_results("SELECT p.*, pr.name AS project_name FROM {$payments} p LEFT JOIN {$projects} pr ON pr.id = p.project_id ORDER BY p.id DESC LIMIT 500", ARRAY_A);
        }
        if ($source === 'projects') {
            if (!$this->uapm_ready()) { return array(); }
            $all = array();
            $offset = 0;
            do {
                $batch = UAPM_Projects::get_all(array('limit'=>200,'offset'=>$offset,'orderby'=>'id','order'=>'DESC'));
                foreach ((array)$batch as $row) { $all[] = (array)$row; }
                $count = count((array)$batch);
                $offset += $count;
            } while ($count === 200 && $offset < 5000);
            return $all;
        }
        if ($source === 'wc_orders' && function_exists('wc_get_orders')) {
            $orders = wc_get_orders(array('limit'=>500,'orderby'=>'date','order'=>'DESC','return'=>'objects','status'=>array_keys(wc_get_order_statuses())));
            $out = array();
            foreach ((array)$orders as $order) {
                if (!is_object($order)) { continue; }
                $items = array();
                foreach ($order->get_items() as $item) { $items[] = $item->get_name() . ' × ' . $item->get_quantity(); }
                $out[] = array(
                    'id'=>$order->get_id(),'number'=>$order->get_order_number(),'status'=>$order->get_status(),
                    'total'=>$order->get_total(),'currency'=>$order->get_currency(),'date_created'=>$order->get_date_created() ? $order->get_date_created()->date_i18n('Y-m-d H:i:s') : '',
                    'date_paid'=>$order->get_date_paid() ? $order->get_date_paid()->date_i18n('Y-m-d H:i:s') : '',
                    'customer_id'=>$order->get_customer_id(),'billing_email'=>$order->get_billing_email(),
                    'billing_name'=>trim($order->get_billing_first_name().' '.$order->get_billing_last_name()),
                    'payment_method'=>$order->get_payment_method_title(),'transaction_id'=>$order->get_transaction_id(),
                    'items'=>implode('; ', $items)
                );
            }
            return $out;
        }
        if ($source === 'wc_products' && function_exists('wc_get_products')) {
            $products = wc_get_products(array('limit'=>500,'orderby'=>'date','order'=>'DESC','status'=>array('publish','draft','private')));
            $out = array();
            foreach ((array)$products as $product) {
                if (!is_object($product)) { continue; }
                $out[] = array(
                    'id'=>$product->get_id(),'name'=>$product->get_name(),'sku'=>$product->get_sku(),
                    'type'=>$product->get_type(),'status'=>get_post_status($product->get_id()),
                    'price'=>$product->get_price(),'regular_price'=>$product->get_regular_price(),
                    'sale_price'=>$product->get_sale_price(),'stock_status'=>$product->get_stock_status(),
                    'stock_quantity'=>$product->get_stock_quantity(),'date_created'=>$product->get_date_created() ? $product->get_date_created()->date_i18n('Y-m-d H:i:s') : '',
                    'permalink'=>$product->get_permalink()
                );
            }
            return $out;
        }
        if ($source === 'users') {
            $users = get_users(array('number'=>500,'orderby'=>'registered','order'=>'DESC'));
            $out = array();
            foreach ($users as $user) {
                $out[] = array('id'=>$user->ID,'display_name'=>$user->display_name,'user_login'=>$user->user_login,'user_email'=>$user->user_email,'roles'=>implode(', ',(array)$user->roles),'user_registered'=>$user->user_registered,'posts_count'=>count_user_posts($user->ID));
            }
            return $out;
        }
        if ($source === 'comments') {
            $comments = get_comments(array('number'=>500,'orderby'=>'comment_date','order'=>'DESC','status'=>'all'));
            $out = array();
            foreach ($comments as $comment) {
                $out[] = array('id'=>$comment->comment_ID,'post_title'=>get_the_title($comment->comment_post_ID),'author'=>$comment->comment_author,'author_email'=>$comment->comment_author_email,'content'=>$comment->comment_content,'approved'=>$comment->comment_approved,'date'=>$comment->comment_date,'type'=>$comment->comment_type);
            }
            return $out;
        }
        $post_type = 'post';
        if ($source === 'pages') { $post_type = 'page'; }
        elseif ($source === 'media') { $post_type = 'attachment'; }
        elseif ($source === 'hp_listings') { $post_type = 'hp_listing'; }
        elseif (strpos($source, 'cpt_') === 0) { $post_type = sanitize_key(substr($source, 4)); }
        if (!post_type_exists($post_type)) { return array(); }
        $query = new WP_Query(array('post_type'=>$post_type,'post_status'=>array('publish','private','draft','pending'),'posts_per_page'=>500,'orderby'=>'date','order'=>'DESC','no_found_rows'=>true));
        $out = array();
        foreach ($query->posts as $post) {
            $out[] = array(
                'id'=>$post->ID,'title'=>$post->post_title,'content'=>wp_strip_all_tags($post->post_content),
                'excerpt'=>$post->post_excerpt,'status'=>$post->post_status,'type'=>$post->post_type,
                'author'=>get_the_author_meta('display_name',$post->post_author),'slug'=>$post->post_name,
                'date'=>$post->post_date,'modified'=>$post->post_modified,'permalink'=>get_permalink($post),
                'comment_count'=>$post->comment_count,
                'terms'=>$this->post_terms($post->ID, $post->post_type),
                'custom_fields'=>$this->safe_post_meta($post->ID, false),
                'hp_attributes'=>$this->safe_post_meta($post->ID, true)
            );
        }
        return $out;
    }

    private function post_terms($post_id, $post_type) {
        $taxonomies = get_object_taxonomies($post_type, 'names');
        if (!$taxonomies) { return ''; }
        $terms = wp_get_object_terms($post_id, $taxonomies, array('fields'=>'names'));
        return is_wp_error($terms) ? '' : implode(', ', (array)$terms);
    }

    private function safe_post_meta($post_id, $hivepress_only = false) {
        $meta = get_post_meta($post_id);
        $out = array();
        foreach ($meta as $key => $values) {
            $lower = strtolower((string)$key);
            if (preg_match('/password|passwd|token|secret|api.?key|authorization|session/i', $lower)) { continue; }
            if ($hivepress_only && strpos($lower, '_hp_') !== 0 && strpos($lower, 'hp_') !== 0) { continue; }
            if (!$hivepress_only && strpos($key, '_') === 0) { continue; }
            $clean = array();
            foreach ((array)$values as $value) {
                if (is_scalar($value)) { $clean[] = (string)$value; }
                elseif (is_array($value)) { $clean[] = wp_json_encode($value); }
            }
            if ($clean) { $out[$key] = implode(', ', $clean); }
        }
        return $out ? wp_json_encode($out, JSON_UNESCAPED_UNICODE) : '';
    }
    private function cell($row, $key) {
        $value = isset($row[$key]) ? $row[$key] : '';
        if (is_scalar($value)) { return (string)$value; }
        return '';
    }

    public function render() {
        if (!$this->can_manage()) { wp_die('Недостатньо прав.'); }
        $id = absint($_GET['report'] ?? 0);
        $report = $id ? $this->report($id) : null;
        $editing = isset($_GET['edit']);
        $source = $report ? $report['source'] : sanitize_key($_GET['source'] ?? ($this->uapm_ready() ? 'projects' : 'posts'));
        $available_sources = array_keys($this->available_sources());
        if (!in_array($source, $available_sources, true)) { $source = 'posts'; }
        $fields = $this->fields($source);
        $selected = $report ? json_decode($report['fields'], true) : ($source === 'projects' ? array('name','version','github_repository','status') : array('title','date','author','status'));
        if (!is_array($selected)) { $selected = array(); }
        $message = sanitize_key($_GET['message'] ?? '');
        echo '<div class="wrap uarb-wrap"><h1>UA Report Builder</h1><p class="description">Окремий конструктор звітів WordPress, WooCommerce, HivePress та UA Project Manager.</p>';
        if ($message) {
            $messages = array('saved'=>'Звіт збережено.','deleted'=>'Звіт видалено.','updated'=>'Дані проєкту оновлено.','missing'=>'Вкажіть назву та хоча б одне поле.','update_error'=>'Не вдалося оновити проєкт через API UAPM.');
            if (isset($messages[$message])) { echo '<div class="notice notice-info is-dismissible"><p>'.esc_html($messages[$message]).'</p></div>'; }
        }
        echo '<style>
        .uarb-wrap{max-width:1500px}.uarb-panel{background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:18px;margin:16px 0}
        .uarb-toolbar{display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin:12px 0}.uarb-fields{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:8px}
        .uarb-fields label{display:flex;gap:8px;align-items:center;background:#f6f7f7;padding:10px;border-radius:6px}
        .uarb-switch button{margin-right:6px}.uarb-switch .active{background:#135e96;color:#fff;border-color:#135e96}
        .uarb-cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(290px,1fr));gap:14px}.uarb-record{border:1px solid #dcdcde;border-radius:8px;padding:14px;background:#fff;break-inside:avoid}
        .uarb-record h3{margin:0 0 12px}.uarb-field{padding:7px 0;border-bottom:1px solid #eee;overflow-wrap:anywhere}.uarb-field strong{display:block;color:#646970;font-size:12px;margin-bottom:3px}
        .uarb-table-wrap{overflow:auto}.uarb-table-wrap table{border-collapse:collapse;width:100%;background:#fff}.uarb-table-wrap th,.uarb-table-wrap td{border:1px solid #dcdcde;padding:9px;text-align:left;vertical-align:top}
        .uarb-table-wrap th{background:#f0f0f1}.uarb-builder-list{display:flex;flex-wrap:wrap;gap:8px}.uarb-builder-list label{cursor:move}
        @media print{#adminmenumain,#wpadminbar,#wpfooter,.notice,.uarb-no-print,.wrap>h1{display:none!important}#wpcontent{margin:0!important;padding:0!important}.uarb-wrap{max-width:none!important;margin:0!important}.uarb-panel{border:0!important;padding:0!important}.uarb-record{box-shadow:none!important}}
        </style>';
        echo '<div class="uarb-panel uarb-no-print"><h2>Мої звіти</h2><p>Відкрийте збережений звіт або створіть новий макет.</p><div class="uarb-toolbar">';
        foreach ($this->reports() as $saved) {
            echo '<a class="button" href="'.esc_url(add_query_arg(array('page'=>'ua-report-builder','report'=>(int)$saved['id']),admin_url('admin.php'))).'">'.esc_html($saved['title']).'</a>';
        }
        echo '<a class="button button-primary" href="'.esc_url(admin_url('admin.php?page=ua-report-builder&new=1')).'">+ Створити звіт</a></div></div>';

        if (isset($_GET['new']) || $editing || !$report) {
            $edit_id = $editing && $report ? (int)$report['id'] : 0;
            echo '<div class="uarb-panel uarb-no-print"><h2>'.($edit_id?'Налаштувати звіт':'Новий звіт').'</h2>';
            echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="uarb_save_report"><input type="hidden" name="report_id" value="'.$edit_id.'">';
            wp_nonce_field('uarb_save_report');
            echo '<p><label><strong>Назва звіту</strong><br><input class="regular-text" required name="title" value="'.esc_attr($report['title'] ?? '').'"></label></p>';
            echo '<p><label><strong>Джерело даних</strong><br><select name="source" onchange="window.location.href=&quot;admin.php?page=ua-report-builder&amp;new=1&amp;source=&quot;+this.value">';
            foreach ($this->available_sources() as $source_key=>$source_label) {
                echo '<option value="'.esc_attr($source_key).'" '.selected($source,$source_key,false).'>'.esc_html($source_label).'</option>';
            }
            echo '</select></label></p>';
            echo '<h3>Оберіть поля звіту</h3><div class="uarb-fields">';
            foreach ($fields as $key=>$label) {
                echo '<label draggable="true" data-uarb-field="1"><input type="checkbox" name="fields[]" value="'.esc_attr($key).'" '.checked(in_array($key,$selected,true),true,false).'>'.esc_html($label).' <span class="description">↕</span></label>';
            }
            echo '</div><p class="description">Перетягуйте поля мишкою, щоб змінити їх порядок. Порядок буде збережено у звіті. У звіті можна перемикатися між формою та таблицею.</p><script>(function(){var box=document.querySelector(".uarb-fields"),drag=null;if(!box)return;box.querySelectorAll("[data-uarb-field]").forEach(function(item){item.addEventListener("dragstart",function(){drag=item;item.style.opacity=".45";});item.addEventListener("dragend",function(){item.style.opacity="1";drag=null;});item.addEventListener("dragover",function(e){e.preventDefault();if(drag&&drag!==item){var r=item.getBoundingClientRect();box.insertBefore(drag,e.clientY<r.top+r.height/2?item:item.nextSibling);}});});})();</script>';
            echo '<p><button class="button button-primary">Зберегти макет</button></p></form></div>';
        }

        if ($report && !$editing) {
            $rows = $this->rows($report);
            $selected = array_values(array_intersect((array)$selected, array_keys($fields)));
            echo '<div class="uarb-panel"><div class="uarb-toolbar uarb-no-print"><div><h2 style="margin:0">'.esc_html($report['title']).'</h2><span class="description">Записів: '.count($rows).' · Оновлено: '.esc_html($report['updated_at']).'</span></div><span style="flex:1"></span>';
            echo '<a class="button" href="'.esc_url(admin_url('admin.php?page=ua-report-builder&report='.$id.'&edit=1')).'">Налаштувати</a><div class="uarb-switch"><button type="button" class="button active" data-view="form">Форма</button><button type="button" class="button" data-view="table">Таблиця</button></div><button type="button" class="button button-primary" onclick="window.print()">Роздрукувати</button></div>';
            echo '<div id="uarb-form-view" class="uarb-cards">';
            foreach ($rows as $index=>$row) {
                $heading = $report['source']==='projects' ? ($row['name'] ?? 'Проєкт') : ('Платіж #'.($row['id'] ?? ''));
                echo '<article class="uarb-record"><h3>'.esc_html($heading).'</h3>';
                foreach ($selected as $key) {
                    echo '<div class="uarb-field"><strong>'.esc_html($fields[$key] ?? $key).'</strong>'.esc_html($this->cell($row,$key)).'</div>';
                }
                if ($report['source']==='projects' && $this->uapm_ready() && $this->can_manage()) {
                    echo '<details class="uarb-no-print"><summary>Редагувати дозволені поля</summary><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="uarb_update_project"><input type="hidden" name="project_id" value="'.absint($row['id']).'"><input type="hidden" name="report_id" value="'.$id.'">';
                    wp_nonce_field('uarb_update_project');
                    foreach ($this->editable_project_fields() as $key) {
                        echo '<p><label><strong>'.esc_html($fields[$key]).'</strong><br><input class="large-text" name="'.esc_attr($key).'" value="'.esc_attr($row[$key] ?? '').'"></label></p>';
                    }
                    echo '<button class="button button-secondary">Зберегти дозволені поля</button></form></details>';
                }
                echo '</article>';
            }
            if (!$rows) { echo '<p>За цим звітом поки немає даних або UAPM недоступний.</p>'; }
            echo '</div><div id="uarb-table-view" class="uarb-table-wrap" hidden><table><thead><tr>';
            foreach ($selected as $key) { echo '<th>'.esc_html($fields[$key] ?? $key).'</th>'; }
            echo '</tr></thead><tbody>';
            foreach ($rows as $row) { echo '<tr>'; foreach ($selected as $key) { echo '<td>'.esc_html($this->cell($row,$key)).'</td>'; } echo '</tr>'; }
            echo '</tbody></table></div></div>';
            echo '<script>(function(){var f=document.getElementById("uarb-form-view"),t=document.getElementById("uarb-table-view");document.querySelectorAll("[data-view]").forEach(function(b){b.addEventListener("click",function(){var table=b.getAttribute("data-view")==="table";f.hidden=table;t.hidden=!table;document.querySelectorAll("[data-view]").forEach(function(x){x.classList.toggle("active",x===b);});});});})();</script>';
        }
        echo '</div>';
    }
}

UA_Report_Builder::instance();
