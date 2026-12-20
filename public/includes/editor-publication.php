<?php
if(!isset($current,$config))return;
$isDraft=!empty($current['_draft']);
$mainAddress=contact_url($current);
$oldAddresses=array_values(array_diff(contact_link_keys($current),[contact_slug($current)]));
?>
<section class="card mb-4" aria-labelledby="publication-status-heading">
    <div class="card-body">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
            <div>
                <h2 class="h6 mb-2" id="publication-status-heading"><?= h(maintenance_t('Gespeicherter Status','Saved status')) ?></h2>
                <span class="badge <?= $isDraft?'text-bg-secondary':'text-bg-success' ?>"><?= h($isDraft?maintenance_t('Entwurf · nicht öffentlich','Draft · private'):maintenance_t('Öffentlich','Published')) ?></span>
            </div>
            <?php if(!$isDraft): ?><a href="<?= h($mainAddress) ?>" class="btn btn-outline-primary btn-sm" target="_blank" rel="noopener noreferrer"><i class="bi bi-box-arrow-up-right" aria-hidden="true"></i> <?= h(maintenance_t('Öffentliche vCard öffnen','Open public card')) ?></a><?php endif; ?>
        </div>
        <p class="small text-body-secondary"><?= h($isDraft?maintenance_t('Diese Karte und ihre alten Adressen sind nicht öffentlich erreichbar. Du kannst sie unten unter Veröffentlichung freigeben.','This card and its previous addresses are private. Publish it using the publication setting below.'):maintenance_t('Diese Karte ist öffentlich erreichbar. Du kannst sie unten wieder auf Entwurf setzen.','This card is public. You can set it back to draft below.')) ?></p>
        <h3 class="h6"><?= h(maintenance_t('Aktuelle Hauptadresse','Current address')) ?></h3>
        <p class="text-break mb-3"><?php if($isDraft): ?><span><?= h($mainAddress) ?></span><?php else: ?><a href="<?= h($mainAddress) ?>" target="_blank" rel="noopener noreferrer"><?= h($mainAddress) ?></a><?php endif; ?></p>
        <h3 class="h6"><?= h(maintenance_t('Alte Adressen und Weiterleitungen','Previous addresses and redirects')) ?> <span class="text-body-secondary">(<?= count($oldAddresses) ?>)</span></h3>
        <?php if($oldAddresses): ?>
            <p class="small text-body-secondary"><?= h($isDraft?maintenance_t('Diese Adressen bleiben reserviert. Nach Veröffentlichung führen sie direkt zur Hauptadresse.','These addresses remain reserved. Once published, they redirect directly to the current address.'):maintenance_t('Alle alten Adressen führen direkt zur aktuellen Hauptadresse. Geteilte Links und gedruckte QR-Codes bleiben gültig.','Every previous address redirects directly to the current address. Shared links and printed QR codes remain valid.')) ?></p>
            <ul class="mb-0">
                <?php foreach($oldAddresses as $oldSlug): $oldAddress=public_base_url().'/'.rawurlencode($oldSlug); ?>
                    <li class="text-break"><?php if($isDraft): ?><?= h($oldAddress) ?><?php else: ?><a href="<?= h($oldAddress) ?>" target="_blank" rel="noopener noreferrer"><?= h($oldAddress) ?></a><?php endif; ?></li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?><p class="small text-body-secondary mb-0"><?= h(maintenance_t('Noch keine alten Adressen vorhanden.','No previous addresses yet.')) ?></p><?php endif; ?>
    </div>
</section>
