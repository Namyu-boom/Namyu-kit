<?php
$mapConfig=$config??namyu_adventure_config();
$mapImage=$mapConfig['map']['image']??'';
?>
<div class="adventure-map" aria-label="탐색 지역 지도" <?= !empty($admin)?'data-map-editable':'' ?>>
<?php if($mapImage!==''): ?><img class="adventure-map-background" src="<?= $escape($mapImage) ?>" alt="탐색 지도"><?php endif; ?>
<style nonce="<?= $escape($styleNonce??'') ?>"><?php foreach($mapRegions as $index=>$mapRegion): $point=$mapConfig['map']['points'][$mapRegion['id']]??['x'=>20+($index%3)*30,'y'=>20+(intdiv($index,3)%4)*20]; ?>#map-point-<?= (int)$mapRegion['id'] ?>{left:<?= max(5,min(95,(float)$point['x'])) ?>%;top:<?= max(5,min(95,(float)$point['y'])) ?>%}#map-point-<?= (int)$mapRegion['id'] ?> .adventure-region-icon{width:<?= max(16,min(160,(int)($mapConfig['map']['icons'][$mapRegion['id']]['size']??32))) ?>px;height:<?= max(16,min(160,(int)($mapConfig['map']['icons'][$mapRegion['id']]['size']??32))) ?>px}<?php endforeach; ?></style>
<?php foreach($mapRegions as $mapRegion): ?><a id="map-point-<?= (int)$mapRegion['id'] ?>" class="adventure-map-point" draggable="false" href="<?= !empty($admin)?'#':'/explore?region_id='.(int)$mapRegion['id'].'#explore-region-'.(int)$mapRegion['id'] ?>"><?php $regionIcon=$mapConfig['map']['icons'][$mapRegion['id']]['image']??'';if($regionIcon!==''): ?><img class="adventure-region-icon" draggable="false" src="<?= $escape($regionIcon) ?>" alt=""><?php else: ?><span aria-hidden="true">●</span><?php endif; ?><?= $escape($mapRegion['name']) ?><?= ($mapRegion['status']??'published')!=='published'?' (비공개)':'' ?></a><?php endforeach; ?>
<?php if(!$mapRegions): ?><p>표시할 지역이 없습니다.</p><?php endif; ?></div>
<?php if(!empty($admin)): ?><p data-map-status role="status">지역을 드래그하거나 방향키로 옮긴 뒤 맵 배치를 저장하세요.</p><?php endif; ?>
