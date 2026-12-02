<?php
http_response_code(404);

$pageTitle       = 'Sayfa Bulunamadı';
$pageDescription = 'Aradığınız sayfa bulunamadı veya taşınmış olabilir.';
$pageRobots      = 'noindex, nofollow';

require_once __DIR__ . '/includes/header.php';
?>

<section class="section">
    <div class="container container--narrow">
        <div class="not-found theme-bordo">
            <span class="eyebrow">Hata kodu</span>
            <div class="not-found__code" aria-hidden="true">404</div>
            <h1 class="t-heading">Aradığınız koku bulunamadı</h1>
            <p class="lead">
                Ulaşmaya çalıştığınız sayfa kaldırılmış, adı değişmiş veya hiç var olmamış olabilir.
                Koleksiyonu gezerek imza kokunuzu keşfetmeye devam edebilirsiniz.
            </p>

            <form action="/koleksiyon" method="GET" class="input-group not-found__search" role="search">
                <input type="search" name="q" class="input" placeholder="Parfüm, marka veya nota ara..." aria-label="Parfüm ara">
                <button type="submit" class="btn btn--primary">Ara</button>
            </form>

            <div class="cluster">
                <a href="/" class="btn btn--outline">Ana Sayfaya Dön</a>
                <a href="/koleksiyon" class="btn btn--ghost">Koleksiyonu Keşfet</a>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
