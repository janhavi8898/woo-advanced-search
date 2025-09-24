<?php
/**
 * Plugin Name: Custom advanced search woocommerce product
 * Description: A fast, non-AJAX search for WooCommerce products .
 * Version: 1.2.0
 * Author: Your Name
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

add_filter('posts_search', 'include_sku_in_product_search', 10, 2);

function include_sku_in_product_search($search, $wp_query) {
    global $wpdb;

    if (!is_admin() && $wp_query->is_search() && $wp_query->get('post_type') === 'product') {
        $search_term = $wp_query->get('s');
        if ($search_term) {
            $search = " AND (
            {$wpdb->posts}.post_title LIKE '%" . esc_sql($search_term) . "%'
            OR {$wpdb->posts}.ID IN (
            SELECT post_id FROM {$wpdb->postmeta}
            WHERE meta_key = '_sku' AND meta_value LIKE '%" . esc_sql($search_term) . "%'
            )
        ) ";
    }
}

return $search;
}


add_shortcode('woocommerce_advanced_search_form', 'woocommerce_advanced_search_form_func');
function woocommerce_advanced_search_form_func() {
    ob_start();
    // Fetch all attributes and their terms for JS usage
    $all_attributes = wc_get_attribute_taxonomies();
    $terms_by_attr = [];

    foreach ($all_attributes as $attr) {
        $taxonomy = 'pa_' . $attr->attribute_name;
        $terms = get_terms($taxonomy, ['hide_empty' => false]);
        $terms_by_attr[$taxonomy] = array_map(function ($term) {
            return ['slug' => $term->slug, 'name' => $term->name];
        }, $terms);
    }
    ?>

    <style>
        .woocommerce-advanced-search {
            display: flex;
            flex-wrap: wrap;
            gap: 20px;
            align-items: flex-end;
            background: #f9f9f9;
            padding: 20px;
            border-radius: 12px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
            margin-bottom: 30px;
        }

        .woocommerce-advanced-search .search-group {
            flex: 1 1 200px;
            display: flex;
            flex-direction: column;
        }

        .woocommerce-advanced-search label {
            margin-bottom: 5px;
            font-weight: 600;
            font-size: 14px;
            color: #333;
        }

        .woocommerce-advanced-search input,
        .woocommerce-advanced-search select {
            padding: 10px;
            border-radius: 8px;
            border: 1px solid #ccc;
            font-size: 14px;
            background: #fff;
            width: 100%;
        }

        .price-range-wrapper {
            flex: 2 1 300px;
        }

        .woocommerce-advanced-search button[type="submit"] {
            padding: 12px 25px;
            background: #0071a1;
            color: #fff;
            font-weight: 600;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            transition: background 0.3s ease;
        }

        .woocommerce-advanced-search button[type="submit"]:hover {
            background: #005f87;
        }

        #price-range-slider {
            margin-top: 8px;
        }

        @media (max-width: 768px) {
            .woocommerce-advanced-search {
                flex-direction: column;
            }
            .woocommerce-advanced-search button[type="submit"] {
                width: 100%;
            }
        }
    </style>

    <form method="get" class="woocommerce-advanced-search" id="advanced_search">
        <div class="search-group">
            <label>Keyword</label>
            <input type="text" name="search_keyword" placeholder="Search..." value="<?php echo esc_attr($_GET['search_keyword'] ?? ''); ?>" />
        </div>

        <div class="search-group">
            <label>Category</label>
            <select name="product_cat">
                <option value="">All Categories</option>
                <?php foreach (get_terms('product_cat') as $cat): ?>
                    <option value="<?php echo esc_attr($cat->slug); ?>" <?php selected($_GET['product_cat'] ?? '', $cat->slug); ?>>
                        <?php echo esc_html($cat->name); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="search-group">
            <label>Tag</label>
            <select name="product_tag">
                <option value="">All Tags</option>
                <?php foreach (get_terms('product_tag') as $tag): ?>
                    <option value="<?php echo esc_attr($tag->slug); ?>" <?php selected($_GET['product_tag'] ?? '', $tag->slug); ?>>
                        <?php echo esc_html($tag->name); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="search-group">
            <label>Attribute</label>
            <select name="attribute_taxonomy" id="attribute_taxonomy">
                <option value="">Select Attribute</option>
                <?php foreach ($all_attributes as $attr): ?>
                    <option value="pa_<?php echo esc_attr($attr->attribute_name); ?>" <?php selected($_GET['attribute_taxonomy'] ?? '', 'pa_' . $attr->attribute_name); ?>>
                        <?php echo esc_html($attr->attribute_label); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <!-- Term Dropdown -->
        <div class="search-group">
            <label>Attribute Option</label>
            <select name="attribute_term" id="attribute_term">
                <option value="">Select Option</option>
            </select>
        </div>

        
    <div class="search-group price-range-wrapper">
        <label>
            Price Range:
            <span id="price-range-display">
                <?php
                if (!empty($_GET['min_price']) || !empty($_GET['max_price'])) {
                    $min = !empty($_GET['min_price']) ? '$' . esc_html($_GET['min_price']) : '';
                    $max = !empty($_GET['max_price']) ? '$' . esc_html($_GET['max_price']) : '';
                    echo trim($min . ' - ' . $max, ' -');
                } else {
                    echo 'Any';
                }
                ?>
            </span>
        </label>
        <div id="price-range-slider"></div>
    </div>
    <!-- other filters & submit button -->




        <button type="submit">Search</button>
    </form>

    <div class="woocommerce-advanced-search-results">

        <?php
$paged = max(1, get_query_var('paged') ?: get_query_var('page'));

if ($_GET) {
    $args = [
        'post_type'      => 'product',
        'post_status'    => 'publish',
        'posts_per_page' => 10,
        'paged'          => $paged,
        'meta_query'     => [],
        'tax_query'      => ['relation' => 'AND'],
    ];

    // Keyword / Product name
    if (!empty($_GET['search_keyword'])) {
    $search_term = sanitize_text_field($_GET['search_keyword']);

    // Try to find exact match by post title
    global $wpdb;
    $exact_match_id = $wpdb->get_var($wpdb->prepare("
        SELECT ID FROM {$wpdb->posts}
        WHERE post_type = 'product'
        AND post_status = 'publish'
        AND post_title = %s
        LIMIT 1
    ", $search_term));

    if ($exact_match_id) {
        // Show only this exact match product
        $args['post__in'] = [$exact_match_id];
        unset($args['s']); // Remove the default search
    } else {
        // Use default fuzzy WooCommerce search
        $args['s'] = $search_term;
    }
}

    // Product Category
    if (!empty($_GET['product_cat'])) {
        $args['tax_query'][] = [
            'taxonomy' => 'product_cat',
            'field'    => 'slug',
            'terms'    => sanitize_text_field($_GET['product_cat']),
        ];
    }

    // Product Tag
    if (!empty($_GET['product_tag'])) {
        $args['tax_query'][] = [
            'taxonomy' => 'product_tag',
            'field'    => 'slug',
            'terms'    => sanitize_text_field($_GET['product_tag']),
        ];
    }

    // Attribute filter (e.g., pa_color, pa_size)
    if (!empty($_GET['attribute_taxonomy']) && !empty($_GET['attribute_term'])) {
        $args['tax_query'][] = [
            'taxonomy' => sanitize_text_field($_GET['attribute_taxonomy']),
            'field'    => 'slug',
            'terms'    => sanitize_text_field($_GET['attribute_term']),
        ];
    }

    // Variation option (filtering by a specific variation attribute value)
    if (!empty($_GET['variation_attr']) && !empty($_GET['variation_value'])) {
        $args['tax_query'][] = [
            'taxonomy' => sanitize_text_field($_GET['variation_attr']),
            'field'    => 'slug',
            'terms'    => sanitize_text_field($_GET['variation_value']),
        ];
    }

    // Price Range Filter
    if (!empty($_GET['min_price']) || !empty($_GET['max_price'])) {
        $price_query = [
            'key'     => '_price',
            'type'    => 'NUMERIC',
        ];

        if (!empty($_GET['min_price']) && !empty($_GET['max_price'])) {
            $price_query['value']   = [(float) $_GET['min_price'], (float) $_GET['max_price']];
            $price_query['compare'] = 'BETWEEN';
        } elseif (!empty($_GET['min_price'])) {
            $price_query['value']   = (float) $_GET['min_price'];
            $price_query['compare'] = '>=';
        } elseif (!empty($_GET['max_price'])) {
            $price_query['value']   = (float) $_GET['max_price'];
            $price_query['compare'] = '<=';
        }

        $args['meta_query'][] = $price_query;
    }

    // Avoid empty meta_query breaking the query
    if (empty($args['meta_query'])) {
        unset($args['meta_query']);
    }

    $query = new WP_Query($args);

    if ($query->have_posts()) {
        echo '<ul class="products columns-4">';
        while ($query->have_posts()) {
            $query->the_post();
            wc_get_template_part('content', 'product');
        }
        echo '</ul>';

        // Pagination
        echo '<div class="woocommerce-pagination">';
        echo paginate_links([
            'total'   => $query->max_num_pages,
            'current' => $paged,
        ]);
        echo '</div>';
    } else {
        echo '<p>No products found matching your criteria.</p>';
    }

    wp_reset_postdata();
}



        ?>
    </div>

    <script>
        const termsMap = <?php echo json_encode($terms_by_attr); ?>;
        const attrSelect = document.getElementById('attribute_taxonomy');
        const termSelect = document.getElementById('attribute_term');

        function updateTermDropdown(tax) {
            termSelect.innerHTML = '<option value="">Select Option</option>';
            if (termsMap[tax]) {
                termsMap[tax].forEach(term => {
                    const opt = document.createElement('option');
                    opt.value = term.slug;
                    opt.textContent = term.name;
                    termSelect.appendChild(opt);
                });
            }
        }

        attrSelect.addEventListener('change', function () {
            updateTermDropdown(this.value);
        });

        document.getElementById('woocommerce-advanced-search').addEventListener('submit', function (e) {
            e.preventDefault();

            const formData = new FormData(this);
            fetch('<?php echo admin_url('admin-ajax.php'); ?>', {
                method: 'POST',
                body: new URLSearchParams([...formData, ['action', 'woocommerce_advanced_search']])
            })
            .then(res => res.text())
            .then(html => {
                document.getElementById('ajax-search-results').innerHTML = html;
            });
        });
    </script>

<!-- Load noUiSlider -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/noUiSlider/15.7.0/nouislider.min.css">
<script src="https://cdnjs.cloudflare.com/ajax/libs/noUiSlider/15.7.0/nouislider.min.js"></script>
<script>
    
document.addEventListener('DOMContentLoaded', function () {
    const priceSlider = document.getElementById('price-range-slider');
    const display = document.getElementById('price-range-display');
    const form = document.getElementById('advanced_search'); // Make sure your form has this ID
    let priceChanged = false;

    // Initialize the slider
    noUiSlider.create(priceSlider, {
        start: [0, 1000], // Static initial range
        connect: true,
        range: {
            min: 0,
            max: 1000
        },
        step: 10,
        tooltips: [true, true],
        format: {
            to: value => Math.round(value),
            from: value => Number(value)
        }
    });

    // Update display text
    priceSlider.noUiSlider.on('update', function (values) {
        display.innerText = `$${values[0]} - $${values[1]}`;
    });

    // Mark as changed when the user sets new values
    priceSlider.noUiSlider.on('set', function () {
        priceChanged = true;
    });

    // Before form submit, dynamically add hidden inputs only if price range was changed
    if (form) {
        form.addEventListener('submit', function (e) {
            if (priceChanged) {
                const [minPrice, maxPrice] = priceSlider.noUiSlider.get();

                const minInput = document.createElement('input');
                minInput.type = 'hidden';
                minInput.name = 'min_price';
                minInput.value = minPrice;

                const maxInput = document.createElement('input');
                maxInput.type = 'hidden';
                maxInput.name = 'max_price';
                maxInput.value = maxPrice;

                form.appendChild(minInput);
                form.appendChild(maxInput);
            }
        });
    }

    // Attribute selector logic (unchanged)
    const attributeTermsMap = <?php echo json_encode($terms_by_attr); ?>;
    const attrSelect = document.getElementById('attribute_taxonomy');
    const termSelect = document.getElementById('attribute_term');

    function updateTermOptions(selectedTax) {
        termSelect.innerHTML = '<option value="">Select Option</option>';
        if (attributeTermsMap[selectedTax]) {
            attributeTermsMap[selectedTax].forEach(term => {
                const opt = document.createElement('option');
                opt.value = term.slug;
                opt.textContent = term.name;
                termSelect.appendChild(opt);
            });

            const preselected = "<?php echo esc_js($_GET['attribute_term'] ?? ''); ?>";
            if (preselected) termSelect.value = preselected;
        }
    }

    if (attrSelect) {
        attrSelect.addEventListener('change', function () {
            updateTermOptions(this.value);
        });

        if (attrSelect.value) {
            updateTermOptions(attrSelect.value);
        }
    }
});


</script>

<?php
return ob_get_clean();
}