<?php
/**
 * SulAIt! - public landing page.
 * Shown to visitors BEFORE login/registration. Presentation only:
 * it links to the existing login.php and register.php and changes nothing else.
 */
require_once __DIR__ . '/includes/bootstrap.php';

if (is_logged_in()) {
    redirect('dashboard.php');
}

$register = e(url('register.php'));
$login    = e(url('login.php'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#174b36">
    <meta name="description" content="SulAIt! helps households plan groceries, follow a budget, and shop together. Buy smarter. Waste less.">
    <title>SulAIt! — Buy Smarter. Waste Less.</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="<?= e(url('assets/css/landing.css?v=1')) ?>" rel="stylesheet">
</head>
<body>
<a class="skip" href="#about">Skip to content</a>

<header class="nav" id="top">
    <a class="brand" href="<?= e(url('index.php')) ?>"><span class="mark" aria-hidden="true">S!</span>SulAIt!</a>
    <button class="nav-toggle" type="button" aria-expanded="false" aria-controls="navMenu" aria-label="Open menu"><span></span><span></span><span></span></button>
    <nav class="nav-menu" id="navMenu" aria-label="Main">
        <a href="#about">About</a>
        <a href="#how">How it works</a>
        <a href="#features">Features</a>
        <a href="#roles">Who it’s for</a>
        <span class="nav-cta">
            <a class="btn btn-ghost" href="<?= $login ?>">Log In</a>
            <a class="btn btn-solid" href="<?= $register ?>">Get Started</a>
        </span>
    </nav>
</header>

<main>
    <!-- HERO -->
    <section class="hero">
        <div class="hero-copy reveal">
            <span class="pill"><i></i> Household grocery planning</span>
            <h1>Buy Smarter.<br><em>Waste Less.</em></h1>
            <p class="lead">SulAIt! helps your household plan groceries, stay within a budget, and shop together — all in one simple place.</p>
            <div class="hero-actions">
                <a class="btn btn-solid btn-lg" href="<?= $register ?>">Get Started <span aria-hidden="true">→</span></a>
                <a class="btn btn-ghost btn-lg" href="<?= $login ?>">Log In</a>
            </div>
            <ul class="ticks"><li>Made for households</li><li>Easy to follow</li><li>Clear roles</li></ul>
        </div>

        <div class="hero-visual reveal" aria-hidden="true">
            <div class="blob"></div>
            <div class="list-card">
                <div class="list-top"><span>This week’s groceries</span><b>₱3,500</b></div>
                <div class="bar"><i style="width:68%"></i></div>
                <ul>
                    <li><span class="dot">R</span><div><strong>Rice</strong><small>5 kg</small></div><em>✓</em></li>
                    <li><span class="dot o">E</span><div><strong>Eggs</strong><small>1 tray</small></div><em>✓</em></li>
                    <li><span class="dot g">T</span><div><strong>Tomatoes</strong><small>½ kg</small></div><em class="todo"></em></li>
                </ul>
            </div>
            <div class="float f1"><b>✓</b> Budget on track</div>
            <div class="float f2"><b>2</b> shoppers, one plan</div>
        </div>
    </section>

    <!-- ABOUT -->
    <section class="section about" id="about">
        <div class="sec-head reveal">
            <span class="pill pill-soft">What is SulAIt!?</span>
            <h2>One shared plan for your household’s groceries.</h2>
            <p>Most households shop without a clear plan, so money gets spent twice and food gets wasted. SulAIt! brings the plan, the budget, and the shopping trip together, so everyone knows what to buy and how much to spend.</p>
        </div>
        <div class="trio">
            <article class="reveal"><span class="ico">1</span><h3>Plan</h3><p>Decide what your household needs before you go to the store.</p></article>
            <article class="reveal"><span class="ico">2</span><h3>Budget</h3><p>Set how much to spend and keep an eye on it as you go.</p></article>
            <article class="reveal"><span class="ico">3</span><h3>Shop together</h3><p>One person plans, another shops, and the purchase is confirmed.</p></article>
        </div>
    </section>

    <!-- HOW IT WORKS -->
    <section class="section how" id="how">
        <div class="sec-head reveal center">
            <span class="pill pill-soft">How it works</span>
            <h2>From household setup to checkout.</h2>
        </div>
        <ol class="steps">
            <li class="reveal"><b>01</b><h3>Set up your household</h3><p>Create a household as the Owner, or join one with an invite code as a Member.</p></li>
            <li class="reveal"><b>02</b><h3>Prepare the grocery list</h3><p>Add your products, set a budget, build the list, and assign a household shopper.</p></li>
            <li class="reveal"><b>03</b><h3>Shop and confirm</h3><p>The shopper follows the list, records what was bought, and confirms the purchase.</p></li>
        </ol>
    </section>

    <!-- FEATURES -->
    <section class="section" id="features">
        <div class="sec-head reveal center">
            <span class="pill pill-soft">What you can do</span>
            <h2>Everything your household needs, in one place.</h2>
        </div>
        <div class="grid">
            <article class="card reveal"><span class="ico">⌂</span><h3>Household</h3><p>Create a household or join one with an invite code.</p></article>
            <article class="card reveal"><span class="ico">▦</span><h3>Products</h3><p>Keep the products your household buys organised in one list.</p></article>
            <article class="card reveal"><span class="ico">₱</span><h3>Budgets</h3><p>Set a grocery budget and follow how it is being used.</p></article>
            <article class="card reveal"><span class="ico">☷</span><h3>Grocery Lists</h3><p>Prepare a list, add items, and assign a shopper.</p></article>
            <article class="card reveal"><span class="ico">✓</span><h3>Shopping</h3><p>Record what was bought and confirm the purchase.</p></article>
            <article class="card reveal"><span class="ico">▤</span><h3>Reports</h3><p>Review purchases, expenses, price history, and pantry inventory.</p></article>
        </div>
    </section>

    <!-- ROLES -->
    <section class="section roles" id="roles">
        <div class="roles-inner">
            <div class="sec-head reveal">
                <span class="pill pill-dark">Two roles, one plan</span>
                <h2>Made for the people who share a kitchen.</h2>
                <p>Everyone has a clear part, so nothing gets missed.</p>
            </div>
            <div class="role-cards">
                <article class="role reveal"><small>Household Owner</small><h3>Plans the groceries</h3><p>Sets up the household, manages products and budgets, creates grocery lists, and assigns a shopper.</p></article>
                <article class="role reveal"><small>Household Member</small><h3>Does the shopping</h3><p>Opens the assigned list, buys the items, records the purchase, and confirms it.</p></article>
            </div>
        </div>
    </section>

    <!-- CTA -->
    <section class="cta reveal">
        <h2>Take control of your grocery budget.</h2>
        <p>Create your account and set up your household in a few simple steps.</p>
        <div class="hero-actions center">
            <a class="btn btn-lime btn-lg" href="<?= $register ?>">Get Started <span aria-hidden="true">→</span></a>
            <a class="btn btn-outline-light btn-lg" href="<?= $login ?>">I already have an account</a>
        </div>
    </section>
</main>

<footer class="foot">
    <a class="brand" href="#top"><span class="mark" aria-hidden="true">S!</span>SulAIt!</a>
    <span>Buy smarter. Waste less.</span>
    <nav aria-label="Footer"><a href="<?= $login ?>">Log In</a><a href="<?= $register ?>">Create account</a></nav>
    <small>&copy; <?= e(date('Y')) ?> SulAIt!</small>
</footer>

<script>
(function () {
    var t = document.querySelector('.nav-toggle'), m = document.getElementById('navMenu');
    t.addEventListener('click', function () {
        var o = m.classList.toggle('open');
        t.setAttribute('aria-expanded', o ? 'true' : 'false');
        t.setAttribute('aria-label', o ? 'Close menu' : 'Open menu');
    });
    m.addEventListener('click', function (e) { if (e.target.tagName === 'A') { m.classList.remove('open'); t.setAttribute('aria-expanded', 'false'); } });
    var items = document.querySelectorAll('.reveal');
    if (!('IntersectionObserver' in window) || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        items.forEach(function (i) { i.classList.add('in'); }); return;
    }
    document.documentElement.classList.add('js');
    var io = new IntersectionObserver(function (es) { es.forEach(function (e) { if (e.isIntersecting) { e.target.classList.add('in'); io.unobserve(e.target); } }); }, { threshold: .12 });
    items.forEach(function (i) { io.observe(i); });
})();
</script>
</body>
</html>
