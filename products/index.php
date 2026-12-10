<?php
/**
 * SulAIt! - products/index.php
 * Phase 7: Household Product Management
 * Phase 11: Delete button (with confirmation) for the Household Owner.
 *
 * Household Owners can add, edit and delete products.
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
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="page-title mb-1">Household Products</h1>
        <p class="text-muted mb-0">
            Manage and browse the grocery products used by
            <?= e($household['household_name']) ?>.
        </p>
    </div>

    <div>
        <?= status_badge($role) ?>
    </div>
</div>

<?php if ($isOwner): ?>

    <!-- ===================== ADD PRODUCT ===================== -->

    <div class="card mb-4">
        <div class="card-body p-4">

            <h2 class="h5 mb-3">Add a Grocery Product</h2>

            <p class="text-muted small">
                Add a product to your household catalog.
                Product names with the same default unit cannot be duplicated.
            </p>

            <form method="post" action="<?= e(url('products/process.php')) ?>">

                <?= csrf_field() ?>

                <input type="hidden" name="action" value="create">

                <div class="row g-3">

                    <!-- Product Name -->
                    <div class="col-md-6">
                        <label for="product_name" class="form-label">
                            Product Name
                        </label>

                        <input
                            type="text"
                            class="form-control"
                            id="product_name"
                            name="product_name"
                            maxlength="100"
                            value="<?= e(old('product_name')) ?>"
                            placeholder="Example: Jasmine Rice"
                            required
                        >
                    </div>

                    <!-- Category -->
                    <div class="col-md-6">
                        <label for="category_id" class="form-label">
                            Category
                        </label>

                        <select
                            class="form-select"
                            id="category_id"
                            name="category_id"
                            required
                        >
                            <option value="">Select a category</option>

                            <?php foreach ($categories as $category): ?>
                                <option
                                    value="<?= e((string) $category['category_id']) ?>"
                                    <?= selected_attr(
                                        old('category_id'),
                                        $category['category_id']
                                    ) ?>
                                >
                                    <?= e($category['category_name']) ?>
                                </option>
                            <?php endforeach; ?>

                        </select>
                    </div>

                    <!-- Default Unit -->
                    <div class="col-md-6">
                        <label for="default_unit" class="form-label">
                            Default Unit
                        </label>

                        <select
                            class="form-select"
                            id="default_unit"
                            name="default_unit"
                            required
                        >
                            <option value="">Select a unit</option>

                            <?php
                            $units = [
                                'pcs'  => 'Pieces (pcs)',
                                'kg'   => 'Kilogram (kg)',
                                'g'    => 'Gram (g)',
                                'L'    => 'Liter (L)',
                                'mL'   => 'Milliliter (mL)',
                                'pack' => 'Pack',
                                'bottle' => 'Bottle',
                                'can'  => 'Can',
                                'box'  => 'Box',
                                'sack' => 'Sack',
                                'dozen' => 'Dozen',
                            ];
                            ?>

                            <?php foreach ($units as $value => $label): ?>
                                <option
                                    value="<?= e($value) ?>"
                                    <?= selected_attr(old('default_unit'), $value) ?>
                                >
                                    <?= e($label) ?>
                                </option>
                            <?php endforeach; ?>

                        </select>

                        <div class="form-text">
                            Choose the usual unit used when buying this product.
                        </div>
                    </div>

                    <!-- Active Status -->
                    <div class="col-md-6">
                        <label class="form-label d-block">
                            Product Status
                        </label>

                        <div class="form-check form-switch mt-2">
                            <input
                                class="form-check-input"
                                type="checkbox"
                                role="switch"
                                id="is_active"
                                name="is_active"
                                value="1"
                                <?= old('is_active', '1') === '1' ? 'checked' : '' ?>
                            >

                            <label class="form-check-label" for="is_active">
                                Active product
                            </label>
                        </div>

                        <div class="form-text">
                            Active products are available for use in future grocery workflows.
                        </div>
                    </div>

                </div>

                <div class="mt-4">
                    <button type="submit" class="btn btn-primary">
                        Add Product
                    </button>
                </div>

            </form>

        </div>
    </div>

<?php else: ?>

    <div class="alert alert-info mb-4">
        You are viewing your household's product catalog.
        Only the Household Owner can add products.
    </div>

<?php endif; ?>


<!-- ===================== SEARCH AND FILTER ===================== -->

<div class="card mb-4">
    <div class="card-body p-3">

        <form method="get" action="<?= e(url('products/')) ?>">
            <div class="row g-2 align-items-end">

                <div class="col-md-6">
                    <label for="search" class="form-label">
                        Search Products
                    </label>

                    <input
                        type="search"
                        class="form-control"
                        id="search"
                        name="search"
                        value="<?= e($search) ?>"
                        placeholder="Search by product name..."
                    >
                </div>

                <div class="col-md-4">
                    <label for="filter_category" class="form-label">
                        Filter by Category
                    </label>

                    <select
                        class="form-select"
                        id="filter_category"
                        name="category_id"
                    >
                        <option value="">All Categories</option>

                        <?php foreach ($categories as $category): ?>
                            <option
                                value="<?= e((string) $category['category_id']) ?>"
                                <?= selected_attr(
                                    $categoryFilter,
                                    $category['category_id']
                                ) ?>
                            >
                                <?= e($category['category_name']) ?>
                            </option>
                        <?php endforeach; ?>

                    </select>
                </div>

                <div class="col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-primary flex-grow-1">
                        Search
                    </button>

                    <a
                        href="<?= e(url('products/')) ?>"
                        class="btn btn-outline-secondary"
                    >
                        Reset
                    </a>
                </div>

            </div>
        </form>

    </div>
</div>


<!-- ===================== PRODUCT DISPLAY ===================== -->

<div class="card">
    <div class="card-body p-4">

        <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
            <h2 class="h5 mb-0">Product Catalog</h2>

            <span class="text-muted small">
                <?= count($products) ?>
                product<?= count($products) === 1 ? '' : 's' ?> found
            </span>
        </div>

        <?php if (empty($products)): ?>

            <div class="text-center py-5">
                <h3 class="h6">No products found</h3>

                <p class="text-muted mb-0">
                    <?php if ($search !== '' || $categoryFilter !== null): ?>
                        Try changing your search or category filter.
                    <?php else: ?>
                        Your household does not have any products yet.
                    <?php endif; ?>
                </p>
            </div>

        <?php else: ?>

            <div class="table-responsive">
                <table class="table table-hover align-middle">

                    <thead>
                        <tr>
                            <th>Product Name</th>
                            <th>Category</th>
                            <th>Default Unit</th>
                            <th>Status</th>
                            <?php if ($isOwner): ?><th>Actions</th><?php endif; ?>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($products as $product): ?>

                            <tr>
                                <td class="fw-semibold">
                                    <?= e($product['product_name']) ?>
                                </td>

                                <td>
                                    <?= e($product['category_name']) ?>
                                </td>

                                <td>
                                    <?= e($product['default_unit']) ?>
                                </td>

                                <td>
                                    <?= (int) $product['is_active'] === 1
                                        ? status_badge('active')
                                        : '<span class="badge text-bg-secondary">Inactive</span>' ?>
                                </td>
                                <?php if ($isOwner): ?>
                                <td>
                                    <details>
                                        <summary class="btn btn-sm btn-outline-primary">Edit</summary>
                                        <form method="post" action="<?= e(url('products/process.php')) ?>" class="border rounded p-3 mt-2 bg-light">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="update">
                                            <input type="hidden" name="product_id" value="<?= e($product['product_id']) ?>">
                                            <label class="form-label">Product Name</label>
                                            <input class="form-control mb-2" name="product_name" maxlength="100" value="<?= e($product['product_name']) ?>" required>
                                            <label class="form-label">Category</label>
                                            <select class="form-select mb-2" name="category_id" required>
                                                <?php foreach ($categories as $category): ?>
                                                    <option value="<?= e($category['category_id']) ?>" <?= selected_attr($product['category_id'], $category['category_id']) ?>><?= e($category['category_name']) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <label class="form-label">Default Unit</label>
                                            <select class="form-select mb-2" name="default_unit" required>
                                                <?php foreach (['pcs','kg','g','L','mL','pack','bottle','can','box','sack','dozen'] as $unit): ?>
                                                    <option value="<?= e($unit) ?>" <?= selected_attr($product['default_unit'], $unit) ?>><?= e($unit) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <div class="form-check mb-2">
                                                <input class="form-check-input" type="checkbox" name="is_active" value="1" id="active_<?= e($product['product_id']) ?>" <?= (int)$product['is_active'] === 1 ? 'checked' : '' ?>>
                                                <label class="form-check-label" for="active_<?= e($product['product_id']) ?>">Active product</label>
                                            </div>
                                            <button class="btn btn-primary btn-sm" type="submit">Save Changes</button>
                                        </form>
                                    </details>

                                    <!-- Phase 11: delete (POST + CSRF + confirmation) -->
                                    <form method="post" action="<?= e(url('products/process.php')) ?>" class="mt-2"
                                          data-confirm="<?= e('Delete the product "' . $product['product_name'] . '"? This cannot be undone. Products with purchase history cannot be deleted; deactivate them instead.') ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="product_id" value="<?= e($product['product_id']) ?>">
                                        <button class="btn btn-sm btn-outline-danger" type="submit">Delete</button>
                                    </form>
                                </td>
                                <?php endif; ?>
                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>
            </div>

        <?php endif; ?>

    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
