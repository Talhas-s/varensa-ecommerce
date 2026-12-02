<?php
/**
 * Ürün kartı (ana sayfa, koleksiyon, favoriler, benzer ürünler).
 * Görsel alanı: baskın akorun hafif ortam ışıltısı, köşede favori kalbi ve (varsa) tek sade rozet.
 * Alt alan: marka, ad, nokta + ana akor/hacim, fiyat ve "Sepete Ekle".
 *
 * Beklenen alanlar: id, slug, name, image, price, old_price (ops.), stock, brand_name,
 * accords (ops.), volume (ops.), category_name (ops.)
 */
function render_product_card(PDO $db, array $p, string $redirect = '/'): string
{
    $stock   = (int)$p['stock'];
    $isFav   = in_array((int)$p['id'], user_favorite_ids($db), true);
    $url     = '/urun/' . rawurlencode((string)$p['slug']);
    $oldRaw  = $p['old_price'] ?? null;
    $hasOld  = price_discount($p['price'], $oldRaw) !== null;
    $accords = product_accords($p);
    $lead    = (string)($accords[0]['name'] ?? '');
    $scent   = $lead !== '' ? scent_css($lead, true) : 'scent-default';
    $gender  = gender_tag($p['category_name'] ?? '');
    $volume  = trim((string)($p['volume'] ?? ''));
    $meta    = array_values(array_filter([$lead, $volume], fn($v) => $v !== ''));

    ob_start(); ?>
    <article class="pcard <?= e($scent) ?><?= $stock <= 0 ? ' is-soldout' : '' ?>">
        <div class="pcard__media">
            <a href="<?= e($url) ?>" class="pcard__imglink" tabindex="-1">
                <?php if (!empty($p['image'])): ?>
                    <img src="/assets/uploads/<?= e($p['image']) ?>" alt="<?= e(product_img_alt($p)) ?>" loading="lazy" decoding="async">
                <?php endif; ?>
            </a>

            <?php if ($stock <= 0): ?>
                <span class="pcard__tag">Tükendi</span>
            <?php elseif ($gender): ?>
                <span class="pcard__tag"><?= e($gender['label']) ?></span>
            <?php endif; ?>

            <form method="POST" action="/favori-islem" class="pcard__fav" data-ajax="fav">
                <?= csrf_field() ?>
                <input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>">
                <input type="hidden" name="redirect" value="<?= e($redirect) ?>">
                <button type="submit" class="fav-btn<?= $isFav ? ' is-active' : '' ?>"
                        aria-label="<?= $isFav ? 'Favorilerden çıkar' : 'Favorilere ekle' ?>: <?= e($p['name']) ?>">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78L12 21.23l8.84-8.84a5.5 5.5 0 0 0 0-7.78z"/></svg>
                </button>
            </form>
        </div>

        <a href="<?= e($url) ?>" class="pcard__body">
            <span class="pcard__brand" lang="en"><?= e($p['brand_name'] ?? 'VARENSA') ?></span>
            <h3 class="pcard__name"><?= e($p['name']) ?></h3>
            <?php if ($meta): ?>
                <span class="pcard__meta"><i class="pcard__dot" aria-hidden="true"></i><?= e(implode(' · ', $meta)) ?></span>
            <?php endif; ?>
        </a>

        <div class="pcard__cta">
            <span class="pcard__pricebox">
                <span class="price"><?= e(money_try($p['price'])) ?></span>
                <?php if ($hasOld): ?>
                    <s class="price price--old"><?= e(money_try($oldRaw)) ?></s>
                <?php endif; ?>
            </span>
            <?php if ($stock > 0): ?>
                <form method="POST" action="/sepet-islem" data-ajax="cart">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="add">
                    <input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>">
                    <input type="hidden" name="quantity" value="1">
                    <input type="hidden" name="redirect" value="<?= e($redirect) ?>">
                    <button type="submit" class="btn btn--outline btn--block pcard__add" aria-label="Sepete ekle: <?= e($p['name']) ?>">Sepete Ekle</button>
                </form>
            <?php else: ?>
                <button type="button" class="btn btn--block pcard__add" disabled>Tükendi</button>
            <?php endif; ?>
        </div>
    </article>
    <?php
    return (string)ob_get_clean();
}
