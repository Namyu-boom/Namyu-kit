<?php
declare(strict_types=1);

// 장착형 스킬 아이템. 정의는 adventure 설정의 skillItems(기반 아이템 1개당 1개),
// 캐릭터별 강화 단계·장착 여부는 character_skill_items 에 둔다. 아이템을 1개 이상 가지고 있어야 효과가 있다.

function namyu_migrate_skill_items(): void
{
    $db = namyu_db();
    if ($db->query("SELECT 1 FROM schema_migrations WHERE version='2026-10-26-skill-items'")->fetchColumn()) {
        return;
    }
    $db->exec(
        "CREATE TABLE IF NOT EXISTS character_skill_items (character_id BIGINT UNSIGNED NOT NULL,entry_id VARCHAR(16) NOT NULL,level TINYINT UNSIGNED NOT NULL DEFAULT 0,equipped TINYINT(1) NOT NULL DEFAULT 0,PRIMARY KEY(character_id,entry_id),FOREIGN KEY(character_id) REFERENCES characters(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    );
    $db->exec("INSERT IGNORE INTO schema_migrations(version) VALUES ('2026-10-26-skill-items')");
}

// 효과 목록. kind: passive(장착하면 항상) / active(전투 행동, 한 턴 사용). enemy: 적에게 거는 효과.
function namyu_skill_effects(): array
{
    return [
        "critDamage" => ["family" => "공격", "kind" => "passive", "label" => "크리티컬 위력 +{v}%", "unit" => "%"],
        "critRate" => ["family" => "공격", "kind" => "passive", "label" => "크리티컬 확률 +{v}%p", "unit" => "%p"],
        "attack" => ["family" => "공격", "kind" => "passive", "label" => "공격력 +{v}", "unit" => ""],
        "sureCrit" => ["family" => "공격", "kind" => "active", "label" => "확정 크리티컬 (다음 공격)", "unit" => ""],
        "evasionDown" => ["family" => "공격", "kind" => "active", "enemy" => true, "label" => "적 회피율 -{v}%p (이번·다음 턴)", "unit" => "%p"],
        "defense" => ["family" => "방어", "kind" => "passive", "label" => "방어력 +{v}", "unit" => ""],
        "guard" => ["family" => "방어", "kind" => "passive", "label" => "강한 방어: 받는 피해 -{v}%", "unit" => "%"],
        "redirect" => ["family" => "방어", "kind" => "active", "enemy" => true, "label" => "적 공격 대상 변경 (이번 턴, 다른 적을 공격)", "unit" => ""],
        "attackDown" => ["family" => "방어", "kind" => "active", "enemy" => true, "label" => "적 공격력 -{v}% (이번 턴)", "unit" => "%"],
        "agility" => ["family" => "민첩", "kind" => "passive", "label" => "민첩 +{v}", "unit" => ""],
        "sureEvade" => ["family" => "민첩", "kind" => "active", "label" => "확정 회피 (이번 턴)", "unit" => ""],
        "flee" => ["family" => "민첩", "kind" => "active", "label" => "도주 (체력 감소 없이 퇴장)", "unit" => ""],
        "skip" => ["family" => "민첩", "kind" => "active", "enemy" => true, "label" => "적 공격 생략 (이번 턴)", "unit" => ""],
        "dropRate" => ["family" => "조사", "kind" => "passive", "label" => "아이템 드랍 확률 +{v}%p", "unit" => "%p"],
    ];
}

function namyu_skill_rules(?array $config = null): array
{
    $rules = ($config ?? namyu_adventure_config())["skillRules"] ?? [];
    return [
        "slots" => max(1, min(10, (int) ($rules["slots"] ?? 3))),
        "maxLevel" => max(0, min(20, (int) ($rules["maxLevel"] ?? 5))),
    ];
}

function namyu_skill_value(array $entry, int $level): float
{
    return (float) ($entry["value"] ?? 0) + (float) ($entry["valuePerLevel"] ?? 0) * $level;
}

function namyu_skill_cost(array $entry, int $level): int
{
    return max(0, (int) ($entry["cost"] ?? 0) - (int) ($entry["costDropPerLevel"] ?? 0) * $level);
}

// 다음 단계 강화 비용: 기본값 × 다음 단계, 성공률은 단계마다 감소.
function namyu_skill_enhance_cost(array $entry, int $level): array
{
    $next = $level + 1;
    return [
        "currency" => (int) ($entry["enhanceCurrency"] ?? 0) * $next,
        "material" => (int) ($entry["enhanceMaterial"] ?? 0),
        "materialQuantity" => (int) ($entry["enhanceMaterialQuantity"] ?? 0) * $next,
        "rate" => max(0, min(100, (int) ($entry["enhanceRate"] ?? 100) - (int) ($entry["enhanceRateDrop"] ?? 0) * $level)),
    ];
}

function namyu_skill_describe(array $entry, int $level): string
{
    $effect = namyu_skill_effects()[$entry["effect"]] ?? null;
    if ($effect === null) {
        return "";
    }
    $text = str_replace("{v}", (string) namyu_skill_value($entry, $level), $effect["label"]);
    if (!empty($effect["enemy"])) {
        $text .= ($entry["target"] ?? "single") === "all" ? " · 적 전체" : " · 적 하나";
    }
    if ($effect["kind"] === "active") {
        $cost = namyu_skill_cost($entry, $level);
        $text .= ($entry["costType"] ?? "mp") === "uses" ? " · 전투당 " . max(1, $cost) . "회" : " · 마력 " . $cost;
    }
    return $text;
}

// 캐릭터가 가진 스킬 아이템 목록(보유 수량·강화 단계·장착 여부 포함).
function namyu_character_skill_items(int $character, ?array $config = null): array
{
    $config ??= namyu_adventure_config();
    $stmt = namyu_db()->prepare("SELECT entry_id,level,equipped FROM character_skill_items WHERE character_id=?");
    $stmt->execute([$character]);
    $states = [];
    foreach ($stmt->fetchAll() as $row) {
        $states[$row["entry_id"]] = ["level" => (int) $row["level"], "equipped" => (bool) $row["equipped"]];
    }
    $stmt = namyu_db()->prepare("SELECT item_id,quantity FROM character_inventory WHERE character_id=? AND quantity>0");
    $stmt->execute([$character]);
    $owned = array_column($stmt->fetchAll(), "quantity", "item_id");
    $list = [];
    foreach ($config["skillItems"] ?? [] as $id => $entry) {
        if (!isset($owned[(int) $entry["item"]])) {
            continue;
        }
        $list[$id] = $entry + ["id" => (string) $id, "level" => $states[$id]["level"] ?? 0, "equipped" => $states[$id]["equipped"] ?? false];
    }
    return $list;
}

// 전투에 들고 가는 장비: 패시브 합계와 액티브 목록.
function namyu_character_gear(int $character, ?array $config = null): array
{
    $passive = [];
    $actives = [];
    $limit = namyu_skill_rules($config)["slots"];
    foreach (array_filter(namyu_character_skill_items($character, $config), static fn(array $entry): bool => $entry["equipped"]) as $id => $entry) {
        if ($limit-- <= 0) {
            break;
        }
        $kind = namyu_skill_effects()[$entry["effect"]]["kind"] ?? null;
        if ($kind === "passive") {
            $passive[$entry["effect"]] = ($passive[$entry["effect"]] ?? 0) + namyu_skill_value($entry, $entry["level"]);
        } elseif ($kind === "active") {
            $cost = namyu_skill_cost($entry, $entry["level"]);
            $actives[$id] = [
                "name" => $entry["name"],
                "effect" => $entry["effect"],
                "value" => namyu_skill_value($entry, $entry["level"]),
                "target" => ($entry["target"] ?? "single") === "all" ? "all" : "single",
                "costType" => ($entry["costType"] ?? "mp") === "uses" ? "uses" : "mp",
                "cost" => $cost,
                "usesLeft" => ($entry["costType"] ?? "mp") === "uses" ? max(1, $cost) : null,
                "description" => namyu_skill_describe($entry, $entry["level"]),
            ];
        }
    }
    return ["passive" => $passive, "actives" => $actives];
}

function namyu_skill_owned_entry(int $character, string $entryId): array
{
    $entry = namyu_character_skill_items($character)[$entryId] ?? null;
    if ($entry === null) {
        throw new RuntimeException("가지고 있는 스킬 아이템이 아닙니다.");
    }
    return $entry;
}

function namyu_skill_set_equipped(int $character, string $entryId, bool $equip): string
{
    $db = namyu_db();
    $db->beginTransaction();
    try {
        $db->prepare("SELECT id FROM characters WHERE id=? FOR UPDATE")->execute([$character]);
        $entry = namyu_skill_owned_entry($character, $entryId);
        if ($equip) {
            $equipped = count(array_filter(namyu_character_skill_items($character), static fn(array $item): bool => $item["equipped"]));
            $slots = namyu_skill_rules()["slots"];
            if (!$entry["equipped"] && $equipped >= $slots) {
                throw new RuntimeException("장착 칸(" . $slots . "칸)이 가득 찼습니다. 다른 스킬을 먼저 해제해 주세요.");
            }
        }
        $db->prepare("INSERT INTO character_skill_items(character_id,entry_id,level,equipped) VALUES (?,?,0,?) ON DUPLICATE KEY UPDATE equipped=VALUES(equipped)")
            ->execute([$character, $entryId, $equip ? 1 : 0]);
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $error;
    }
    return $entry["name"] . ($equip ? " 장착" : " 해제");
}

// 강화: 재화·재료를 먼저 쓰고 성공 확률로 단계를 올린다. 실패해도 비용은 소모된다.
function namyu_skill_enhance(int $user, int $character, string $entryId): string
{
    $db = namyu_db();
    $db->beginTransaction();
    try {
        $owned = $db->prepare('SELECT id FROM characters WHERE id=? AND owner_id=? AND status="approved" FOR UPDATE');
        $owned->execute([$character, $user]);
        if (!$owned->fetchColumn()) {
            throw new RuntimeException("캐릭터를 확인해 주세요.");
        }
        $entry = namyu_skill_owned_entry($character, $entryId);
        $maxLevel = namyu_skill_rules()["maxLevel"];
        if ($entry["level"] >= $maxLevel) {
            throw new RuntimeException("최대 강화 단계(" . $maxLevel . ")입니다.");
        }
        $cost = namyu_skill_enhance_cost($entry, $entry["level"]);
        if ($cost["rate"] < 1) {
            throw new RuntimeException("성공 확률이 0%라 더 강화할 수 없습니다.");
        }
        if ($cost["currency"] > 0) {
            namyu_wallet($user);
            $pay = $db->prepare("UPDATE user_wallets SET balance=balance-? WHERE user_id=? AND balance>=?");
            $pay->execute([$cost["currency"], $user, $cost["currency"]]);
            if ($pay->rowCount() !== 1) {
                throw new RuntimeException("재화가 부족합니다. (필요 " . $cost["currency"] . ")");
            }
        }
        if ($cost["material"] > 0 && $cost["materialQuantity"] > 0) {
            $reserved = $db->prepare("SELECT COUNT(*) FROM room_furniture WHERE character_id=? AND item_id=?");
            $reserved->execute([$character, $cost["material"]]);
            // 강화 대상 아이템 자체를 재료로 쓰면 1개는 남겨 둔다.
            $keep = (int) $reserved->fetchColumn() + ($cost["material"] === (int) $entry["item"] ? 1 : 0);
            $use = $db->prepare("UPDATE character_inventory SET quantity=quantity-? WHERE character_id=? AND item_id=? AND quantity>=?");
            $use->execute([$cost["materialQuantity"], $character, $cost["material"], $cost["materialQuantity"] + $keep]);
            if ($use->rowCount() !== 1) {
                throw new RuntimeException("재료가 부족합니다. (" . (namyu_item($cost["material"])["name"] ?? "재료") . " " . $cost["materialQuantity"] . "개 필요)");
            }
        }
        $success = random_int(1, 100) <= $cost["rate"];
        if ($success) {
            $db->prepare("INSERT INTO character_skill_items(character_id,entry_id,level,equipped) VALUES (?,?,1,0) ON DUPLICATE KEY UPDATE level=level+1")->execute([$character, $entryId]);
        }
        namyu_economy_log($user, $character, "enhance", $cost["material"], $cost["materialQuantity"], -$cost["currency"], ["name" => $entry["name"], "from" => $entry["level"], "success" => $success, "rate" => $cost["rate"]]);
        $db->commit();
        return $entry["name"] . ($success ? " 강화 성공! +" . ($entry["level"] + 1) : " 강화 실패. 비용만 소모되었습니다. (성공률 " . $cost["rate"] . "%)");
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $error;
    }
}

function namyu_save_skill_item(array $config, array $input, string $id): array
{
    $effects = namyu_skill_effects();
    $effect = (string) ($input["effect"] ?? "");
    if (!isset($effects[$effect])) {
        throw new RuntimeException("효과를 선택해 주세요.");
    }
    $item = (int) ($input["item"] ?? 0);
    if (namyu_item($item, true) === null) {
        throw new RuntimeException("기반 아이템을 선택해 주세요.");
    }
    foreach ($config["skillItems"] ?? [] as $otherId => $other) {
        if ((string) $otherId !== $id && (int) $other["item"] === $item) {
            throw new RuntimeException("이미 다른 스킬 아이템에 쓰인 아이템입니다.");
        }
    }
    $material = (int) ($input["enhanceMaterial"] ?? 0);
    if ($material > 0 && namyu_item($material, true) === null) {
        throw new RuntimeException("강화 재료 아이템을 확인해 주세요.");
    }
    return [
        "item" => $item,
        "effect" => $effect,
        "value" => max(0, min(10000, round((float) ($input["value"] ?? 0), 2))),
        "valuePerLevel" => max(0, min(10000, round((float) ($input["valuePerLevel"] ?? 0), 2))),
        "target" => ($input["target"] ?? "single") === "all" ? "all" : "single",
        "costType" => ($input["costType"] ?? "mp") === "uses" ? "uses" : "mp",
        "cost" => max(0, min(10000, (int) ($input["cost"] ?? 0))),
        "costDropPerLevel" => max(0, min(10000, (int) ($input["costDropPerLevel"] ?? 0))),
        "enhanceCurrency" => max(0, min(1000000, (int) ($input["enhanceCurrency"] ?? 0))),
        "enhanceMaterial" => $material,
        "enhanceMaterialQuantity" => max(0, min(999, (int) ($input["enhanceMaterialQuantity"] ?? 0))),
        "enhanceRate" => max(0, min(100, (int) ($input["enhanceRate"] ?? 100))),
        "enhanceRateDrop" => max(0, min(100, (int) ($input["enhanceRateDrop"] ?? 0))),
    ];
}
