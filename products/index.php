
<?php
/**
 * SulAIt! - products/index.php
 * Phase 7: Household Product Management
 *
 * Household Owners can add products.
 * Household Members can view and search products.
 */

require_once __DIR__ . '/../includes/bootstrap.php';

require_login();

/* ===================== ACTIVE HOUSEHOLD ===================== */

$household = require_active_household();

$householdId = (int) $household['household_id'];
$role        = (string) $household['role'];
$isOwner     = ($role === 'owner');

/* ===================== SEARCH AND FILTER ===================== */

$search = get_string('search');
$categoryFilter = get_int('category_id');

$categories = [];
$products = [];

try {
    // Categories are shared across all households.
    $stmt = $pdo->query(
        'SELECT category_id, category_name
           FROM categories
          ORDER BY category_name ASC'
    );

    $categories = $stmt->fetchAll();

    // Build the product query using prepared parameters.
    $sql = '
        SELECT
            p.product_id,
            p.product_name,
            p.default_unit,
            p.is_active,
            p.created_at,
            c.category_id,
            c.category_name
        FROM products p
        INNER JOIN categories c
            ON c.category_id = p.category_id
        WHERE p.household_id = :household_id
    ';

    $params = [
        ':household_id' => $householdId
    ];

    // Search by product name.
    if ($search !== '') {
        $sql .= ' AND p.product_name LIKE :search';
        $params[':search'] = '%' . $search . '%';
    }

    // Filter by category.
    if ($categoryFilter !== null) {
        $sql .= ' AND p.category_id = :category_id';
        $params[':category_id'] = $categoryFilter;
    }

    $sql .= ' ORDER BY p.product_name ASC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $products = $stmt->fetchAll();

} catch (PDOException $ex) {
    log_exception($ex, 'load household products');
    flash_error('Products could not be loaded. Please try again.');
}

/* ===================== PAGE DISPLAY ===================== */

$pageTitle = 'Products';
$activeNav = 'products';

require __DIR__ . '/../includes/header.php';

$activeCount = 0;
foreach ($products as $item) {
    if ((int) $item['is_active'] === 1) {
        $activeCount++;
    }
}
$inactiveCount = count($products) - $activeCount;

$units = [
    'pcs' => 'Pieces (pcs)',
    'kg' => 'Kilogram (kg)',
    'g' => 'Gram (g)',
    'L' => 'Liter (L)',
    'mL' => 'Milliliter (mL)',
    'pack' => 'Pack',
    'bottle' => 'Bottle',
    'can' => 'Can',
    'box' => 'Box',
    'sack' => 'Sack',
    'dozen' => 'Dozen',
];
?>

<div class="management-page products-page">

    <section class="products-hero mb-4">
        <div class="products-hero-copy">
            <span class="products-eyebrow">HOUSEHOLD INVENTORY</span>
            <h1 class="page-title mb-2">Grocery Products</h1>
            <p class="mb-0">
                Keep your household's grocery items organized in one simple catalog.
                Browse, search, and manage the products you use.
            </p>
        </div>
        <div class="products-hero-action">
            <?= status_badge($role) ?>
            <?php if ($isOwner): ?>
                <button type="button" class="btn btn-light products-add-button"
                        data-bs-toggle="modal" data-bs-target="#addProductModal">
                    <span aria-hidden="true">+</span> Add a Grocery Product
                </button>
            <?php endif; ?>
        </div>
    </section>

    <?php if (!$isOwner): ?>
        <div class="alert alert-info mb-4">
            You can browse your household's grocery products. Only the Household Owner can add or manage products.
        </div>
    <?php endif; ?>

    <section class="products-summary-grid mb-4" aria-label="Product summary">
        <div class="products-summary-card">
            <span class="products-summary-label">Products shown</span>
            <strong><?= count($products) ?></strong>
            <small>Matching your current filters</small>
        </div>
        <div class="products-summary-card">
            <span class="products-summary-label">Active</span>
            <strong><?= $activeCount ?></strong>
            <small>Available for grocery workflows</small>
        </div>
        <div class="products-summary-card">
            <span class="products-summary-label">Inactive</span>
            <strong><?= $inactiveCount ?></strong>
            <small>Kept in your catalog history</small>
        </div>
    </section>

    <!-- Search and category filters -->
    <section class="products-toolbar mb-4">
        <form method="get" action="<?= e(url('products/')) ?>" class="products-filter-form">
            <div class="products-search-field">
                <label for="search" class="form-label">Find a product</label>
                <input type="search" class="form-control" id="search" name="search"
                       value="<?= e($search) ?>" placeholder="Search rice, milk, vegetables...">
            </div>
            <div class="products-category-field">
                <label for="filter_category" class="form-label">Category</label>
                <select class="form-select" id="filter_category" name="category_id">
                    <option value="">All categories</option>
                    <?php foreach ($categories as $category): ?>
                        <option value="<?= e((string) $category['category_id']) ?>"
                            <?= selected_attr($categoryFilter, $category['category_id']) ?>>
                            <?= e($category['category_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="products-filter-actions">
                <button type="submit" class="btn btn-primary">Apply</button>
                <a href="<?= e(url('products/')) ?>" class="btn btn-outline-secondary">Clear</a>
            </div>
        </form>
        <?php if ($search !== '' || $categoryFilter !== null): ?>
            <div class="products-filter-note">
                Showing filtered results
                <?php if ($search !== ''): ?>for <strong><?= e($search) ?></strong><?php endif; ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- Product catalog -->
    <section class="products-catalog-section">
        <div class="products-catalog-heading mb-3">
            <div>
                <h2 class="h4 mb-1">Your Product Collection</h2>
                <p class="text-muted small mb-0">A quick visual overview of your household grocery items.</p>
            </div>
            <span class="products-result-count"><?= count($products) ?> item<?= count($products) === 1 ? '' : 's' ?></span>
        </div>

        <?php if (empty($products)): ?>
            <div class="products-empty-state">
                <div class="products-empty-icon" aria-hidden="true">▦</div>
                <h3 class="h5 mb-2">
                    <?= ($search !== '' || $categoryFilter !== null) ? 'No matching products' : 'Your catalog is ready for its first product' ?>
                </h3>
                <p class="text-muted mb-3">
                    <?php if ($search !== '' || $categoryFilter !== null): ?>
                        Try a different search term or choose another category.
                    <?php else: ?>
                        Add the grocery items your household commonly buys. You can organize them by category and unit.
                    <?php endif; ?>
                </p>
                <?php if ($isOwner && $search === '' && $categoryFilter === null): ?>
                    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addProductModal">
                        Add your first product
                    </button>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="products-card-grid">
                <?php foreach ($products as $product): ?>
                    <article class="product-item-card">
                        <div class="product-item-top">
                            <div class="product-item-mark" aria-hidden="true">
                                <?= e(strtoupper(substr((string) $product['product_name'], 0, 1))) ?>
                            </div>
                            <?php if ((int) $product['is_active'] === 1): ?>
                                <span class="product-status product-status-active">Active</span>
                            <?php else: ?>
                                <span class="product-status product-status-inactive">Inactive</span>
                            <?php endif; ?>
                        </div>
                        <div class="product-item-content">
                            <span class="product-category-label"><?= e($product['category_name']) ?></span>
                            <h3><?= e($product['product_name']) ?></h3>
                            <div class="product-unit-line">
                                <span class="product-unit-label">Usual buying unit</span>
                                <strong><?= e($product['default_unit']) ?></strong>
                            </div>
                        </div>
                        <?php if ($isOwner): ?>
                            <div class="product-item-footer">
                                <button type="button" class="btn btn-outline-primary btn-sm"
                                        data-bs-toggle="modal"
                                        data-bs-target="#editProductModal<?= e((string) $product['product_id']) ?>">
                                    Manage product
                                </button>
                            </div>
                        <?php endif; ?>
                    </article>

                    <?php if ($isOwner): ?>
                        <div class="modal fade" id="editProductModal<?= e((string) $product['product_id']) ?>"
                             tabindex="-1" aria-labelledby="editProductModalLabel<?= e((string) $product['product_id']) ?>"
                             aria-hidden="true">
                            <div class="modal-dialog modal-dialog-centered">
                                <div class="modal-content product-modal-content">
                                    <div class="modal-header">
                                        <div>
                                            <h2 class="modal-title fs-5" id="editProductModalLabel<?= e((string) $product['product_id']) ?>">
                                                Manage Product
                                            </h2>
                                            <p class="text-muted small mb-0">Update the details for <?= e($product['product_name']) ?>.</p>
                                        </div>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                    </div>
                                    <form method="post" action="<?= e(url('products/process.php')) ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="update">
                                        <input type="hidden" name="product_id" value="<?= e((string) $product['product_id']) ?>">
                                        <div class="modal-body">
                                            <div class="mb-3">
                                                <label for="edit_product_name_<?= e((string) $product['product_id']) ?>" class="form-label">Product Name</label>
                                                <input type="text" class="form-control"
                                                       id="edit_product_name_<?= e((string) $product['product_id']) ?>"
                                                       name="product_name" maxlength="100"
                                                       value="<?= e($product['product_name']) ?>" required>
                                            </div>
                                            <div class="mb-3">
                                                <label for="edit_category_<?= e((string) $product['product_id']) ?>" class="form-label">Category</label>
                                                <select class="form-select" id="edit_category_<?= e((string) $product['product_id']) ?>" name="category_id" required>
                                                    <?php foreach ($categories as $category): ?>
                                                        <option value="<?= e((string) $category['category_id']) ?>"
                                                            <?= selected_attr($product['category_id'], $category['category_id']) ?>>
                                                            <?= e($category['category_name']) ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            <div class="mb-3">
                                                <label for="edit_unit_<?= e((string) $product['product_id']) ?>" class="form-label">Default Unit</label>
                                                <select class="form-select" id="edit_unit_<?= e((string) $product['product_id']) ?>" name="default_unit" required>
                                                    <?php foreach ($units as $value => $label): ?>
                                                        <option value="<?= e($value) ?>" <?= selected_attr($product['default_unit'], $value) ?>>
                                                            <?= e($label) ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            <div class="form-check form-switch">
                                                <input class="form-check-input" type="checkbox" role="switch"
                                                       name="is_active" value="1"
                                                       id="edit_active_<?= e((string) $product['product_id']) ?>"
                                                       <?= (int) $product['is_active'] === 1 ? 'checked' : '' ?>>
                                                <label class="form-check-label" for="edit_active_<?= e((string) $product['product_id']) ?>">
                                                    Active product
                                                </label>
                                            </div>
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                                            <button type="submit" class="btn btn-primary">Save Changes</button>
                                        </div>
                                    </form>
                                    <div class="product-modal-danger-zone">
                                        <div>
                                            <h3 class="h6 text-danger mb-1">Delete Product</h3>
                                            <p class="text-muted small mb-0">
                                                Products linked to purchases, price history, grocery lists, or pantry records cannot be deleted.
                                                Consider deactivating the product instead.
                                            </p>
                                        </div>
                                        <form method="post" action="<?= e(url('products/process.php')) ?>"
                                              onsubmit="return confirm('Delete <?= e(addslashes((string) $product['product_name'])) ?>? This cannot be undone.');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="product_id" value="<?= e((string) $product['product_id']) ?>">
                                            <button type="submit" class="btn btn-outline-danger btn-sm">Delete</button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <?php if ($isOwner): ?>
        <!-- Add Product Popup -->
        <div class="modal fade" id="addProductModal" tabindex="-1"
             aria-labelledby="addProductModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content product-modal-content">
                    <div class="modal-header">
                        <div>
                            <h2 class="modal-title fs-5" id="addProductModalLabel">Add a Grocery Product</h2>
                            <p class="text-muted small mb-0">Add an item to your household's product collection.</p>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <form method="post" action="<?= e(url('products/process.php')) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="create">
                        <div class="modal-body">
                            <div class="mb-3">
                                <label for="product_name" class="form-label">Product Name</label>
                                <input type="text" class="form-control" id="product_name" name="product_name"
                                       maxlength="100" value="<?= e(old('product_name')) ?>"
                                       placeholder="e.g. Jasmine Rice" required>
                            </div>
                            <div class="mb-3">
                                <label for="category_id" class="form-label">Category</label>
                                <select class="form-select" id="category_id" name="category_id" required>
                                    <option value="">Choose a category</option>
                                    <?php foreach ($categories as $category): ?>
                                        <option value="<?= e((string) $category['category_id']) ?>"
                                            <?= selected_attr(old('category_id'), $category['category_id']) ?>>
                                            <?= e($category['category_name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label for="default_unit" class="form-label">Usual Buying Unit</label>
                                <select class="form-select" id="default_unit" name="default_unit" required>
                                    <option value="">Choose a unit</option>
                                    <?php foreach ($units as $value => $label): ?>
                                        <option value="<?= e($value) ?>" <?= selected_attr(old('default_unit'), $value) ?>>
                                            <?= e($label) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="form-text">Choose how your household usually buys this item.</div>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch"
                                       id="is_active" name="is_active" value="1"
                                       <?= old('is_active', '1') === '1' ? 'checked' : '' ?>>
                                <label class="form-check-label" for="is_active">Make this product active</label>
                            </div>
                            <p class="small text-muted mt-3 mb-0">
                                Product names with the same default unit cannot be duplicated in this household.
                            </p>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary">Add Product</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    <?php endif; ?>

</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
