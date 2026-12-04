<?php
/**
 * Plugin Name: Woo Bulk Product Creator
 * Plugin URI: https://github.com/yourusername/woo-bulk-product-creator
 * Description: Bulk upload images and create WooCommerce products with category selection or creation.
 * Version: 1.0.0
 * Author: Your Name
 * Author URI: https://yourwebsite.com
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: woo-bulk-product-creator
 * Requires at least: 5.0
 * Requires PHP: 7.4
 * WC requires at least: 4.0
 * WC tested up to: 8.0
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants
define('WOO_BULK_VERSION', '1.0.0');
define('WOO_BULK_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('WOO_BULK_PLUGIN_URL', plugin_dir_url(__FILE__));
define('WOO_BULK_PLUGIN_BASENAME', plugin_basename(__FILE__));

/**
 * Main plugin class
 */
final class Woo_Bulk_Product_Creator {

    /**
     * Single instance of the plugin
     */
    private static $instance = null;

    /**
     * Get instance
     */
    public static function instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor
     */
    private function __construct() {
        $this->init_hooks();
    }

    /**
     * Initialize hooks
     */
    private function init_hooks() {
        // Activation/deactivation hooks
        register_activation_hook(__FILE__, array($this, 'activate'));
        register_deactivation_hook(__FILE__, array($this, 'deactivate'));

        // Load text domain
        add_action('plugins_loaded', array($this, 'load_textdomain'));

        // Check WooCommerce dependency
        add_action('admin_init', array($this, 'check_dependencies'));

        // Admin menu
        add_action('admin_menu', array($this, 'add_admin_menu'));

        // Enqueue admin assets
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_assets'));

        // AJAX handlers
        add_action('wp_ajax_woo_bulk_upload_images', array($this, 'handle_image_upload'));
        add_action('wp_ajax_woo_bulk_create_products', array($this, 'handle_product_creation'));
        add_action('wp_ajax_woo_bulk_get_categories', array($this, 'handle_get_categories'));
        add_action('wp_ajax_woo_bulk_create_category', array($this, 'handle_create_category'));
    }

    /**
     * Plugin activation
     */
    public function activate() {
        if (!class_exists('WooCommerce')) {
            deactivate_plugins(WOO_BULK_PLUGIN_BASENAME);
            wp_die(
                esc_html__('Woo Bulk Product Creator requires WooCommerce to be installed and active.', 'woo-bulk-product-creator'),
                esc_html__('Plugin Activation Error', 'woo-bulk-product-creator'),
                array('response' => 400)
            );
        }
    }

    /**
     * Plugin deactivation
     */
    public function deactivate() {
        // Cleanup if needed
    }

    /**
     * Load text domain
     */
    public function load_textdomain() {
        load_plugin_textdomain('woo-bulk-product-creator', false, dirname(WOO_BULK_PLUGIN_BASENAME) . '/languages');
    }

    /**
     * Check WooCommerce dependency
     */
    public function check_dependencies() {
        if (!class_exists('WooCommerce')) {
            add_action('admin_notices', array($this, 'woocommerce_missing_notice'));
        }
    }

    /**
     * Show admin notice if WooCommerce is missing
     */
    public function woocommerce_missing_notice() {
        echo '<div class="notice notice-error">';
        echo '<p>' . esc_html__('Woo Bulk Product Creator requires WooCommerce. Please install and activate WooCommerce.', 'woo-bulk-product-creator') . '</p>';
        echo '</div>';
    }

    /**
     * Add admin menu page
     */
    public function add_admin_menu() {
        add_menu_page(
            esc_html__('Bulk Product Creator', 'woo-bulk-product-creator'),
            esc_html__('Bulk Products', 'woo-bulk-product-creator'),
            'manage_options',
            'woo-bulk-product-creator',
            array($this, 'render_admin_page'),
            'dashicons-cart',
            56
        );
    }

    /**
     * Enqueue admin assets
     */
    public function enqueue_admin_assets($hook) {
        if ('toplevel_page_woo-bulk-product-creator' !== $hook) {
            return;
        }

        // Enqueue CSS
        wp_enqueue_style(
            'woo-bulk-admin-css',
            WOO_BULK_PLUGIN_URL . 'assets/css/style.css',
            array(),
            WOO_BULK_VERSION
        );

        // Enqueue JS
        wp_enqueue_script(
            'woo-bulk-admin-js',
            WOO_BULK_PLUGIN_URL . 'assets/js/script.js',
            array('jquery', 'jquery-ui-sortable'),
            WOO_BULK_VERSION,
            true
        );

        // Localize script
        wp_localize_script('woo-bulk-admin-js', 'wooBulkConfig', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('woo_bulk_nonce'),
            'strings' => array(
                'upload_images' => esc_html__('Drag & drop images here or click to upload', 'woo-bulk-product-creator'),
                'uploading' => esc_html__('Uploading...', 'woo-bulk-product-creator'),
                'upload_complete' => esc_html__('Upload Complete', 'woo-bulk-product-creator'),
                'creating_products' => esc_html__('Creating Products...', 'woo-bulk-product-creator'),
                'products_created' => esc_html__('Products Created Successfully', 'woo-bulk-product-creator'),
                'error' => esc_html__('An error occurred', 'woo-bulk-product-creator'),
                'select_category' => esc_html__('Please select or create a product category', 'woo-bulk-product-creator'),
                'upload_images_first' => esc_html__('Please upload images first', 'woo-bulk-product-creator'),
                'file_too_large' => esc_html__('File is too large', 'woo-bulk-product-creator'),
                'invalid_file_type' => esc_html__('Invalid file type', 'woo-bulk-product-creator'),
            ),
        ));
    }

    /**
     * Render admin page
     */
    public function render_admin_page() {
        if (!current_user_can('manage_options')) {
            return;
        }

        $categories = $this->get_product_categories();
        ?>
        <div class="wrap woo-bulk-admin">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>

            <div class="woo-bulk-container">
                <!-- Step 1: Image Upload -->
                <div class="woo-bulk-step" id="step1">
                    <h2><?php esc_html_e('Step 1: Upload Images', 'woo-bulk-product-creator'); ?></h2>
                    <div class="woo-bulk-upload-zone" id="uploadZone">
                        <div class="woo-bulk-upload-content">
                            <span class="dashicons dashicons-upload"></span>
                            <p><?php esc_html_e('Drag & drop images here', 'woo-bulk-product-creator'); ?></p>
                            <p class="woo-bulk-upload-hint"><?php esc_html_e('or', 'woo-bulk-product-creator'); ?></p>
                            <button type="button" class="button button-primary woo-bulk-browse-btn" id="browseBtn">
                                <?php esc_html_e('Browse Files', 'woo-bulk-product-creator'); ?>
                            </button>
                            <input type="file" id="fileInput" multiple accept="image/*" style="display: none;">
                        </div>
                    </div>

                    <div class="woo-bulk-progress" id="uploadProgress" style="display: none;">
                        <div class="woo-bulk-progress-bar">
                            <div class="woo-bulk-progress-fill" id="progressFill"></div>
                        </div>
                        <p id="progressText"><?php esc_html_e('Uploading...', 'woo-bulk-product-creator'); ?></p>
                    </div>

                    <div class="woo-bulk-preview" id="imagePreview" style="display: none;">
                        <h3><?php esc_html_e('Uploaded Images', 'woo-bulk-product-creator'); ?></h3>
                        <div class="woo-bulk-preview-grid" id="previewGrid"></div>
                        <button type="button" class="button button-secondary woo-bulk-clear-btn" id="clearImages">
                            <?php esc_html_e('Clear All', 'woo-bulk-product-creator'); ?>
                        </button>
                        <button type="button" class="button button-primary woo-bulk-next-btn" id="nextStep">
                            <?php esc_html_e('Next Step', 'woo-bulk-product-creator'); ?> &raquo;
                        </button>
                    </div>
                </div>

                <!-- Step 2: Product Settings -->
                <div class="woo-bulk-step woo-bulk-hidden" id="step2">
                    <h2><?php esc_html_e('Step 2: Configure Products', 'woo-bulk-product-creator'); ?></h2>

                    <div class="woo-bulk-form">
                        <div class="woo-bulk-form-row">
                            <label for="productCategory">
                                <?php esc_html_e('Product Category', 'woo-bulk-product-creator'); ?> <span class="required">*</span>
                            </label>
                            <select id="productCategory" class="woo-bulk-category-select">
                                <option value=""><?php esc_html_e('-- Select Category --', 'woo-bulk-product-creator'); ?></option>
                                <?php foreach ($categories as $cat) : ?>
                                    <option value="<?php echo esc_attr($cat->term_id); ?>">
                                        <?php echo esc_html(str_repeat('&nbsp;', $cat->depth * 4) . $cat->name); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <input type="text" id="newCategory" class="woo-bulk-new-category" placeholder="<?php esc_attr_e('Or type new category name', 'woo-bulk-product-creator'); ?>">
                            <button type="button" class="button woo-bulk-create-category" id="createCategory">
                                <?php esc_html_e('Create Category', 'woo-bulk-product-creator'); ?>
                            </button>
                        </div>

                        <div class="woo-bulk-form-row">
                            <label for="productStatus">
                                <?php esc_html_e('Product Status', 'woo-bulk-product-creator'); ?>
                            </label>
                            <select id="productStatus">
                                <option value="draft"><?php esc_html_e('Draft', 'woo-bulk-product-creator'); ?></option>
                                <option value="publish"><?php esc_html_e('Published', 'woo-bulk-product-creator'); ?></option>
                            </select>
                        </div>

                        <div class="woo-bulk-form-row">
                            <label for="productType">
                                <?php esc_html_e('Product Type', 'woo-bulk-product-creator'); ?>
                            </label>
                            <select id="productType">
                                <option value="simple"><?php esc_html_e('Simple Product', 'woo-bulk-product-creator'); ?></option>
                                <option value="variable"><?php esc_html_e('Variable Product', 'woo-bulk-product-creator'); ?></option>
                            </select>
                        </div>

                        <div class="woo-bulk-form-row">
                            <label>
                                <input type="checkbox" id="autoName" checked>
                                <?php esc_html_e('Auto-name products using filename', 'woo-bulk-product-creator'); ?>
                            </label>
                        </div>

                        <div class="woo-bulk-form-row">
                            <label for="productPrice">
                                <?php esc_html_e('Default Price ($)', 'woo-bulk-product-creator'); ?>
                            </label>
                            <input type="number" id="productPrice" step="0.01" min="0" placeholder="0.00">
                        </div>

                        <div class="woo-bulk-form-row full-width">
                            <label for="productDescription">
                                <?php esc_html_e('Default Description', 'woo-bulk-product-creator'); ?>
                            </label>
                            <textarea id="productDescription" rows="4" placeholder="<?php esc_attr_e('Enter product description (optional)', 'woo-bulk-product-creator'); ?>"></textarea>
                        </div>

                        <div class="woo-bulk-actions">
                            <button type="button" class="button button-secondary woo-bulk-back-btn" id="backBtn">
                                &laquo; <?php esc_html_e('Back', 'woo-bulk-product-creator'); ?>
                            </button>
                            <button type="button" class="button button-primary woo-bulk-create-btn" id="createProducts">
                                <?php esc_html_e('Create Products', 'woo-bulk-product-creator'); ?>
                            </button>
                        </div>
                    </div>

                    <div class="woo-bulk-results" id="resultsContainer" style="display: none;">
                        <h3><?php esc_html_e('Results', 'woo-bulk-product-creator'); ?></h3>
                        <div id="resultsContent"></div>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Get product categories
     */
    private function get_product_categories() {
        return get_terms(array(
            'taxonomy'   => 'product_cat',
            'hide_empty' => false,
            'parent'     => 0,
        ));
    }

    /**
     * Handle image upload via AJAX
     */
    public function handle_image_upload() {
        check_ajax_referer('woo_bulk_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => esc_html__('Permission denied', 'woo-bulk-product-creator')));
        }

        $uploaded_images = array();
        $errors = array();

        if (empty($_FILES['images'])) {
            wp_send_json_error(array('message' => esc_html__('No images uploaded', 'woo-bulk-product-creator')));
        }

        // Check if wp_upload_dir works
        $upload_dir = wp_upload_dir();
        if (isset($upload_dir['error'])) {
            wp_send_json_error(array('message' => $upload_dir['error']));
        }

        $allowed_types = array('image/jpeg', 'image/png', 'image/gif', 'image/webp');
        $max_file_size = 10 * 1024 * 1024; // 10MB

        foreach ($_FILES['images']['name'] as $key => $filename) {
            $file_type = $_FILES['images']['type'][$key];
            $file_size = $_FILES['images']['size'][$key];
            $file_tmp = $_FILES['images']['tmp_name'][$key];

            // Validate file type
            if (!in_array($file_type, $allowed_types, true)) {
                $errors[] = array('file' => $filename, 'error' => esc_html__('Invalid file type', 'woo-bulk-product-creator'));
                continue;
            }

            // Validate file size
            if ($file_size > $max_file_size) {
                $errors[] = array('file' => $filename, 'error' => esc_html__('File too large', 'woo-bulk-product-creator'));
                continue;
            }

            // Handle file upload
            require_once(ABSPATH . 'wp-admin', 'includes_file.php');
            $attachment_id = media_handle_upload('images', 0, array(), array('test_form' => false));

            if (is_wp_error($attachment_id)) {
                $errors[] = array('file' => $filename, 'error' => $attachment_id->get_error_message());
                continue;
            }

            $uploaded_images[] = array(
                'id'     => $attachment_id,
                'name'   => basename($filename),
                'url'    => wp_get_attachment_url($attachment_id),
                'thumb'  => wp_get_attachment_image_url($attachment_id, 'thumbnail'),
            );
        }

        wp_send_json_success(array(
            'images'  => $uploaded_images,
            'errors'  => $errors,
            'success' => count($uploaded_images),
            'failed'  => count($errors),
        ));
    }

    /**
     * Handle product creation via AJAX
     */
    public function handle_product_creation() {
        check_ajax_referer('woo_bulk_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => esc_html__('Permission denied', 'woo-bulk-product-creator')));
        }

        $category_id = isset($_POST['category_id']) ? intval($_POST['category_id']) : 0;
        $new_category = sanitize_text_field(isset($_POST['new_category']) ? $_POST['new_category'] : '');
        $status = sanitize_text_field($_POST['status']);
        $product_type = sanitize_text_field($_POST['product_type']);
        $auto_name = isset($_POST['auto_name']) && $_POST['auto_name'] === '1';
        $default_price = isset($_POST['price']) ? floatval($_POST['price']) : 0;
        $default_description = sanitize_textarea_field($_POST['description']);
        $image_ids = isset($_POST['images']) ? array_map('intval', $_POST['images']) : array();

        if (empty($image_ids)) {
            wp_send_json_error(array('message' => esc_html__('No images to create products from', 'woo-bulk-product-creator')));
        }

        // Create or get category
        if (!empty($new_category)) {
            $category = wp_insert_term($new_category, 'product_cat');
            if (is_wp_error($category)) {
                wp_send_json_error(array('message' => $category->get_error_message()));
            }
            $category_id = $category['term_id'];
        }

        $results = array(
            'success' => 0,
            'failed'  => 0,
            'products' => array(),
        );

        foreach ($image_ids as $image_id) {
            // Generate product name from filename if auto-name is enabled
            $product_name = '';
            if ($auto_name) {
                $filename = basename(get_attached_file($image_id));
                $product_name = ucwords(str_replace(array('-', '_'), ' ', pathinfo($filename, PATHINFO_FILENAME)));
            } else {
                $product_name = sprintf(__('Product %d', 'woo-bulk-product-creator'), $image_id);
            }

            // Prepare product data
            $product_data = array(
                'post_title'   => $product_name,
                'post_content' => $default_description,
                'post_status'  => $status,
                'post_type'    => 'product',
                'post_author'  => get_current_user_id(),
            );

            // Insert product
            $product_id = wp_insert_post($product_data, true);

            if (is_wp_error($product_id)) {
                $results['failed']++;
                $results['products'][] = array(
                    'name'  => $product_name,
                    'error' => $product_id->get_error_message(),
                );
                continue;
            }

            // Set product type
            wp_set_object_terms($product_id, $product_type, 'product_type');

            // Set category
            if ($category_id > 0) {
                wp_set_object_terms($product_id, array($category_id), 'product_cat');
            }

            // Set external product URL (required for setting image)
            update_post_meta($product_id, '_virtual', 'yes');
            update_post_meta($product_id, '_regular_price', $default_price);
            update_post_meta($product_id, '_sale_price', $default_price);
            update_post_meta($product_id, '_stock_status', 'instock');
            update_post_meta($product_id, '_visibility', 'visible');

            // Set product image
            if ($default_price > 0) {
                update_post_meta($product_id, '_price', $default_price);
            }

            // Set featured image
            set_post_thumbnail($product_id, $image_id);

            $results['success']++;
            $results['products'][] = array(
                'id'      => $product_id,
                'name'    => $product_name,
                'url'     => get_edit_post_link($product_id, 'admin'),
                'image'   => wp_get_attachmentImageUrl($image_id, 'thumbnail'),
            );
        }

        wp_send_json_success($results);
    }

    /**
     * Handle getting categories via AJAX
     */
    public function handle_get_categories() {
        check_ajax_referer('woo_bulk_nonce', 'nonce');

        $categories = get_terms(array(
            'taxonomy'   => 'product_cat',
            'hide_empty' => false,
        ));

        wp_send_json_success(array('categories' => $categories));
    }

    /**
     * Handle creating category via AJAX
     */
    public function handle_create_category() {
        check_ajax_referer('woo_bulk_nonce', 'nonce');

        $category_name = sanitize_text_field(isset($_POST['name']) ? $_POST['name'] : '');

        if (empty($category_name)) {
            wp_send_json_error(array('message' => esc_html__('Category name is required', 'woo-bulk-product-creator')));
        }

        $category = wp_insert_term($category_name, 'product_cat');

        if (is_wp_error($category)) {
            wp_send_json_error(array('message' => $category->get_error_message()));
        }

        wp_send_json_success(array(
            'term_id'    => $category['term_id'],
            'name'       => $category_name,
            'message'    => esc_html__('Category created successfully', 'woo-bulk-product-creator'),
        ));
    }
}

// Initialize the plugin
Woo_Bulk_Product_Creator::instance();
