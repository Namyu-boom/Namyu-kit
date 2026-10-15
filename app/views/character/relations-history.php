<?php
$relationQuery = namyu_db()->prepare(
    'SELECT r.target_id,r.label,r.description,c.name FROM character_relations r JOIN characters c ON c.id=r.target_id WHERE r.character_id=? AND c.status="approved" ORDER BY r.id',
);
$relationQuery->execute([(int) $character["id"]]);
$canEditRelation = $user !== null && (namyu_is_admin() || (int) $character["ownerId"] === (int) $user["id"]);
?>
<section class="public-board-form">
    <h2>캐릭터 관계</h2>
    <?php foreach ($relationQuery->fetchAll() as $relation): ?><p><a href="/characters?id=<?= (int) $relation[
    "target_id"
] ?>"><?= namyu_escape($relation["name"]) ?></a> · <?= namyu_escape($relation["label"]) ?><br><?= nl2br(
    namyu_escape($relation["description"]),
) ?></p><?php endforeach; ?>
    <?php if ($canEditRelation): ?>
    <form method="post"><input type="hidden" name="csrf_token" value="<?= namyu_escape(
        namyu_csrf_token(),
    ) ?>"><input type="hidden" name="action" value="relation"><label>대상 캐릭터 ID<input type="number" name="target_id" min="1" required></label><label>관계 이름<input name="label" maxlength="100" placeholder="이름을 비우고 저장하면 삭제됩니다."></label><label>설명<textarea name="description" maxlength="3000"></textarea></label><button>관계 저장</button></form>
    <?php endif; ?>
    <?php if (namyu_growth_enabled()): ?>
    <h2>성장 단계 이력</h2>
    <?php foreach (namyu_character_history((int) $character["id"]) as $revision):

        $snapshot = json_decode($revision["documentJson"], true);
        if (!$canEditRelation && ($snapshot["character"]["status"] ?? "") !== "approved") {
            continue;
        }
        ?>
    <details><summary><?= namyu_escape($revision["stage"]) ?> · <?= namyu_escape(
     $revision["createdAt"],
 ) ?></summary><h3><?= namyu_escape($snapshot["character"]["name"] ?? "") ?></h3><p><?= nl2br(
    namyu_escape($snapshot["character"]["profile"] ?? ""),
) ?></p></details>
    <?php
    endforeach;endif; ?>
</section>
