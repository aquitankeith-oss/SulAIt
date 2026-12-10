<?php
/**
 * SulAIt! - public landing page.
 * Presentation only: existing registration and login routes remain unchanged.
 */
require_once __DIR__ . '/includes/bootstrap.php';

if (is_logged_in()) {
    redirect('dashboard.php');
}

$pageTitle = 'Smarter Household Grocery Planning';
$activeNav = 'home';
require __DIR__ . '/includes/header.php';
?>

<div class="landing-page">
    <section class="landing-hero">
        <div class="landing-hero-copy">
            <span class="landing-kicker"><span class="landing-kicker-dot"></span> HOUSEHOLD GROCERY PLANNING</span>
            <h1>Make every grocery trip <em>feel simpler.</em></h1>
            <p class="landing-lead">Plan what your household needs, keep your grocery spending organised, and shop together with a clear plan.</p>
            <div class="landing-actions">
                <a class="btn landing-primary-btn" href="<?= e(url('register.php')) ?>">Get started <span aria-hidden="true">→</span></a>
                <a class="landing-secondary-link" href="<?= e(url('login.php')) ?>">I already have an account</a>
            </div>
            <div class="landing-trust-row">
                <span><b aria-hidden="true">✓</b> Simple to follow</span>
                <span><b aria-hidden="true">✓</b> Made for households</span>
            </div>
        </div>

        <div class="landing-visual" aria-label="Illustration of a household grocery plan">
            <div class="landing-visual-glow"></div>
            <div class="landing-floating-note landing-note-top"><span class="landing-note-icon">✓</span><span><strong>Plan together</strong><small>One shared grocery list</small></span></div>
            <div class="landing-plan-card">
                <div class="landing-plan-head">
                    <div><span class="landing-plan-eyebrow">A CLEARER PLAN</span><h2>This week’s groceries</h2></div>
                    <span class="landing-plan-menu" aria-hidden="true">•••</span>
                </div>
                <div class="landing-plan-budget"><span>Planned budget</span><strong>₱3,500</strong><small>Know what you plan to spend</small></div>
                <div class="landing-plan-list">
                    <div class="landing-plan-item"><span class="landing-food-icon food-rice">R</span><span><strong>Rice</strong><small>5 kg · Essential</small></span><b>✓</b></div>
                    <div class="landing-plan-item"><span class="landing-food-icon food-eggs">E</span><span><strong>Eggs</strong><small>1 tray · Essential</small></span><b>✓</b></div>
                    <div class="landing-plan-item"><span class="landing-food-icon food-greens">T</span><span><strong>Tomatoes</strong><small>½ kg · Fresh produce</small></span><b>✓</b></div>
                </div>
                <div class="landing-plan-footer"><span><i></i> A plan everyone can follow</span><strong>3 items</strong></div>
            </div>
            <div class="landing-floating-note landing-note-bottom"><span class="landing-note-bag">↗</span><span><strong>Ready when you are</strong><small>From planning to shopping</small></span></div>
            <div class="landing-deco-leaf landing-leaf-one"></div>
            <div class="landing-deco-leaf landing-leaf-two"></div>
        </div>
    </section>

    <section class="landing-value-strip" aria-label="SulAIt benefits">
        <div><span class="landing-value-mark">01</span><span><strong>Plan with purpose</strong><small>Know what your household needs.</small></span></div>
        <div><span class="landing-value-mark">02</span><span><strong>Stay organised</strong><small>Keep lists, products, and budgets together.</small></span></div>
        <div><span class="landing-value-mark">03</span><span><strong>Shop as a team</strong><small>Make the owner-shopper handoff clear.</small></span></div>
    </section>

    <section class="landing-how" id="how-it-works">
        <div class="landing-section-heading">
            <span class="landing-kicker">HOW IT WORKS</span>
            <h2>From household setup to checkout.</h2>
            <p>Everything has a place, and every step has a clear next action.</p>
        </div>
        <div class="landing-steps">
            <article class="landing-step-card"><span class="landing-step-number">01</span><div class="landing-step-icon">⌂</div><h3>Set up your household</h3><p>Create a household as the Owner, or join one using an invite code as a Member.</p></article>
            <article class="landing-step-card"><span class="landing-step-number">02</span><div class="landing-step-icon">☷</div><h3>Prepare the grocery list</h3><p>Organise products, set a budget, add the items, and assign a household shopper.</p></article>
            <article class="landing-step-card"><span class="landing-step-number">03</span><div class="landing-step-icon">✓</div><h3>Shop and confirm</h3><p>The assigned Member follows the list, records the purchase, and confirms the shopping trip.</p></article>
        </div>
    </section>

    <section class="landing-roles">
        <div class="landing-roles-copy"><span class="landing-kicker">MADE TO WORK TOGETHER</span><h2>Two people. One shared plan.</h2><p>SulAIt! keeps the household planning and shopping roles easy to understand.</p></div>
        <div class="landing-role-card"><span class="landing-role-label">ACTOR 01</span><div class="landing-role-icon">⌂</div><h3>Household Owner</h3><p>Sets up the household, manages products and budgets, prepares grocery lists, and assigns the shopper.</p><span class="landing-role-flow">PREPARES THE PLAN <b>→</b></span></div>
        <div class="landing-role-card landing-role-member"><span class="landing-role-label">ACTOR 02</span><div class="landing-role-icon">✓</div><h3>Household Member</h3><p>Opens the assigned list, shops for the items, and confirms the purchase details.</p><span class="landing-role-flow">COMPLETES THE SHOP <b>→</b></span></div>
    </section>

    <section class="landing-bottom-cta">
        <div><span class="landing-kicker">A BETTER WAY TO PLAN TOGETHER</span><h2>Start with a clearer grocery plan.</h2><p>Create your account and set up your household in a few simple steps.</p></div>
        <a class="btn landing-primary-btn" href="<?= e(url('register.php')) ?>">Create your account <span aria-hidden="true">→</span></a>
    </section>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
