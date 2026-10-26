<?php
declare(strict_types=1);

function namyu_validate_character_skills(mixed $ids): ?array
{
    if (!is_array($ids) || count($ids) > 100) return null;
    $available = namyu_adventure_config()['skills'] ?? [];
    foreach ($ids as $id) if (!is_string($id) || !isset($available[$id])) return null;
    return array_values(array_unique($ids));
}

function namyu_character_skills(int $character, ?array $config = null): array
{
    $stored = namyu_character_field_values($character)['_battle_skills'] ?? '[]';
    $ids = json_decode($stored, true);
    return array_intersect_key(($config ?? namyu_adventure_config())['skills'] ?? [], array_flip(is_array($ids) ? array_filter($ids, 'is_string') : []));
}

function namyu_save_profile_skills(int $character, int $user, mixed $ids): bool
{
    $ids = namyu_validate_character_skills($ids);
    if ($ids === null) return false;
    $db = namyu_db();
    $db->beginTransaction();
    try {
        $stmt = $db->prepare('SELECT id FROM characters WHERE id=? AND owner_id=? AND status="pending" FOR UPDATE');
        $stmt->execute([$character, $user]);
        if (!$stmt->fetchColumn()) { $db->rollBack(); return false; }
        namyu_store_character_fields($character, ['_battle_skills' => json_encode($ids, JSON_THROW_ON_ERROR)]);
        $db->commit();
        return true;
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}

function namyu_migrate_adventure(): void
{
    $db = namyu_db();
    if (
        $db
            ->query(
                "SELECT 1 FROM schema_migrations WHERE version='2026-10-15-adventure'",
            )
            ->fetchColumn()
    ) {
        return;
    }
    $db->exec(
        "CREATE TABLE IF NOT EXISTS adventure_states (user_id BIGINT UNSIGNED PRIMARY KEY,document_json LONGTEXT NOT NULL,FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    );
    $db->exec(
        "INSERT IGNORE INTO schema_migrations(version) VALUES ('2026-10-15-adventure')",
    );
}

function namyu_adventure_config(): array
{
    $stmt = namyu_db()->prepare(
        "SELECT value_json FROM settings WHERE `key`=?",
    );
    $stmt->execute(["adventure"]);
    return json_decode((string) ($stmt->fetchColumn() ?: "{}"), true) ?: [];
}

function namyu_adventure_state(int $user): array
{
    $stmt = namyu_db()->prepare(
        "SELECT document_json FROM adventure_states WHERE user_id=?",
    );
    $stmt->execute([$user]);
    return json_decode((string) ($stmt->fetchColumn() ?: "{}"), true) ?: [];
}

function namyu_save_adventure_config(array $input): void
{
    $config = namyu_adventure_config();
    $kind = (string) ($input["kind"] ?? "");
    if ($kind === "map") {
        $image = (string) ($input["mapImage"] ?? "");
        if (
            $image !== "" &&
            !preg_match(
                '~^/media\?file=[a-f0-9]{32}\.(?:png|jpe?g|webp|gif)$~D',
                $image,
            )
        ) {
            throw new RuntimeException("지도 이미지를 확인해 주세요.");
        }
        $points = [];
        foreach (namyu_explore_regions(true) as $region) {
            $point = $input["points"][$region["id"]] ?? [];
            $points[$region["id"]] = [
                "x" => max(5, min(95, (float) ($point["x"] ?? 50))),
                "y" => max(5, min(95, (float) ($point["y"] ?? 50))),
            ];
        }
        foreach ($input["points"] ?? [] as $point) {
            if (
                !is_array($point) ||
                !namyu_valid_numeric_fields($point, [
                    "x" => [5, 95],
                    "y" => [5, 95],
                ])
            ) {
                throw new RuntimeException(
                    "지역 좌표는 5~95% 범위의 숫자로 입력해 주세요.",
                );
            }
        }
        $config["map"] = array_replace($config["map"] ?? [], [
            "image" => $image,
            "points" => $points,
        ]);
        foreach (namyu_explore_regions(true) as $region) {
            $rules = $input["rules"][$region["id"]] ?? [];
            $rate = trim((string) ($rules["battleRate"] ?? ""));
            if ($rate !== "" && (!is_numeric($rate) || (float) $rate < 0 || (float) $rate > 100)) {
                throw new RuntimeException("전투 확률은 0~100% 사이로 입력해 주세요.");
            }
            $config["regionRules"][$region["id"]] = [
                "chapter" => mb_substr(trim((string) ($rules["chapter"] ?? "")), 0, 60),
                "battleRate" => $rate === "" ? null : (int) $rate,
            ];
        }
        namyu_db()
            ->prepare(
                "INSERT INTO settings (`key`,value_json) VALUES (?,?) ON DUPLICATE KEY UPDATE value_json=VALUES(value_json)",
            )
            ->execute([
                "adventure",
                json_encode(
                    $config,
                    JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
                ),
            ]);
        return;
    }
    if ($kind === "skillRules") {
        if (!namyu_valid_numeric_fields($input, ["slots" => [1, 10], "maxLevel" => [0, 20]])) {
            throw new RuntimeException("장착 칸과 최대 강화 단계를 확인해 주세요.");
        }
        $config["skillRules"] = ["slots" => (int) ($input["slots"] ?? 3), "maxLevel" => (int) ($input["maxLevel"] ?? 5)];
        namyu_db()
            ->prepare("INSERT INTO settings (`key`,value_json) VALUES (?,?) ON DUPLICATE KEY UPDATE value_json=VALUES(value_json)")
            ->execute(["adventure", json_encode($config, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
        return;
    }
    if ($kind === "stats") {
        $allowed = array_column(namyu_character_stats(), "key");
        foreach (["hp", "mp", "attack", "defense", "agility"] as $field) {
            $value = (string) ($input[$field] ?? "");
            if ($value !== "" && !in_array($value, $allowed, true)) {
                throw new RuntimeException("스탯을 확인해 주세요.");
            }
            $config["stats"][$field] = $value;
        }
        foreach (["hp", "mp"] as $resource) {
            $config["recover"][$resource] =
                ($input["recover_" . $resource] ?? "1") === "1";
        }
        $combat = ["critRate" => [0, 100], "critMultiplier" => [1, 5], "evasionPerAgility" => [0, 10], "evasionMax" => [0, 90], "exitPenalty" => [0, 100], "exitPenaltyFixed" => [0, 10000]];
        if (!namyu_valid_numeric_fields($input, $combat)) {
            throw new RuntimeException("크리티컬·회피 값의 범위를 확인해 주세요.");
        }
        foreach (array_keys($combat) as $field) {
            if (isset($input[$field]) && $input[$field] !== "") {
                $config["combat"][$field] = round((float) $input[$field], 2);
            }
        }
        if (isset($input["exitPenaltyMode"])) {
            $config["combat"]["exitPenaltyMode"] = $input["exitPenaltyMode"] === "fixed" ? "fixed" : "percent";
        }
        namyu_db()
            ->prepare(
                "INSERT INTO settings (`key`,value_json) VALUES (?,?) ON DUPLICATE KEY UPDATE value_json=VALUES(value_json)",
            )
            ->execute([
                "adventure",
                json_encode(
                    $config,
                    JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
                ),
            ]);
        return;
    }
    if (
        !in_array(
            $kind,
            ["recipes", "monsters", "clues", "skills", "outcomes", "groups", "skillItems"],
            true,
        )
    ) {
        throw new RuntimeException("유형을 확인해 주세요.");
    }
    $editingId = trim((string) ($input["id"] ?? ""));
    if (
        $editingId !== "" &&
        (!preg_match('/^[a-f0-9]{16}$/D', $editingId) ||
            !isset($config[$kind][$editingId]))
    ) {
        throw new RuntimeException("수정할 항목을 확인해 주세요.");
    }
    $id = $editingId !== "" ? $editingId : bin2hex(random_bytes(8));
    $name = mb_substr(trim((string) ($input["name"] ?? "")), 0, 100);
    if (
        $name === "" ||
        ($editingId === "" && count($config[$kind] ?? []) >= (in_array($kind, ["clues", "outcomes"], true) ? 2000 : 100))
    ) {
        throw new RuntimeException("이름과 등록 수를 확인해 주세요.");
    }
    $entry = ["name" => $name];
    if ($kind === "outcomes") {
        $region = (int) ($input["region"] ?? 0);
        if (
            !in_array(
                $region,
                array_map(
                    "intval",
                    array_column(namyu_explore_regions(true), "id"),
                ),
                true,
            )
        ) {
            throw new RuntimeException("지역을 선택해 주세요.");
        }
        $monster = (string) ($input["monster"] ?? "");
        $encounterData = $monster !== "" ? namyu_encounter($config, $monster) : null;
        if (
            $monster !== "" &&
            ($encounterData === null ||
                !in_array($region, $encounterData["regions"], true))
        ) {
            throw new RuntimeException(
                "이 지역에 연결된 몬스터를 선택해 주세요.",
            );
        }
        $item = max(0, (int) ($input["rewardItem"] ?? 0));
        if ($item > 0 && namyu_item($item) === null) {
            throw new RuntimeException("공개된 보상 아이템을 선택해 주세요.");
        }
        $entry += [
            "region" => $region,
            "text" => mb_substr(trim((string) ($input["text"] ?? "")), 0, 2000),
            "weight" => max(1, min(10000, (int) ($input["weight"] ?? 1))),
            "rewardItem" => $item,
            "rewardQuantity" => max(
                1,
                min(999, (int) ($input["rewardQuantity"] ?? 1)),
            ),
            "reward" => max(0, min(1000000, (int) ($input["reward"] ?? 0))),
            "monster" => $monster,
        ];
    } elseif ($kind === "skills") {
        $stat = (string) ($input["stat"] ?? "");
        $values = [];
        foreach (namyu_character_stats() as $definition) {
            $values[$definition["key"]] = 0;
            $values[$definition["label"]] = 0;
        }
        if (!array_key_exists($stat, $values)) {
            throw new RuntimeException("기준 스탯을 선택해 주세요.");
        }
        $formula = trim((string) ($input["formula"] ?? ""));
        namyu_battle_formula($formula, $values, $stat, false);
        $entry += [
            "stat" => $stat,
            "formula" => $formula,
            "manaCost" => max(0, min(10000, (int) ($input["manaCost"] ?? 0))),
            "healthCost" => max(0, min(10000, (int) ($input["healthCost"] ?? 0))),
            "effect" =>
                ($input["effect"] ?? "damage") === "heal" ? "heal" : "damage",
        ];
    } elseif ($kind === "recipes") {
        $entry += [
            "material" => max(1, (int) ($input["material"] ?? 0)),
            "quantity" => max(1, min(999, (int) ($input["quantity"] ?? 1))),
            "result" => max(1, (int) ($input["result"] ?? 0)),
            "output" => max(1, min(99, (int) ($input["output"] ?? 1))),
        ];
        $entry += [
            "successRate" => max(
                0,
                min(100, (int) ($input["successRate"] ?? 100)),
            ),
            "consumeOnFailure" => ($input["consumeOnFailure"] ?? "1") === "1",
        ];
        foreach (["material", "result"] as $field) {
            $stmt = namyu_db()->prepare(
                'SELECT id FROM economy_items WHERE id=? AND status="published"',
            );
            $stmt->execute([$entry[$field]]);
            if (!$stmt->fetchColumn()) {
                throw new RuntimeException("공개된 아이템을 선택해 주세요.");
            }
        }
    } elseif ($kind === "skillItems") {
        $entry += namyu_save_skill_item($config, $input, $id);
    } elseif ($kind === "groups") {
        $regions = array_values(array_unique(array_map("intval", (array) ($input["regions"] ?? []))));
        if (array_diff($regions, array_map("intval", array_column(namyu_explore_regions(true), "id"))) !== []) {
            throw new RuntimeException("출현 지역을 확인해 주세요.");
        }
        $members = [];
        foreach ((array) ($input["members"] ?? []) as $member) {
            $monsterId = (string) ($member["monster"] ?? "");
            if ($monsterId === "") {
                continue;
            }
            if (!isset($config["monsters"][$monsterId])) {
                throw new RuntimeException("무리 구성 몬스터를 확인해 주세요.");
            }
            $members[] = ["monster" => $monsterId, "count" => max(1, min(5, (int) ($member["count"] ?? 1)))];
        }
        if ($members === [] || array_sum(array_column($members, "count")) > 10) {
            throw new RuntimeException("무리는 몬스터 1~10마리로 구성해 주세요.");
        }
        $entry += ["regions" => $regions, "members" => array_slice($members, 0, 5)];
    } elseif ($kind === "monsters") {
        $image=isset($input['remove_image'])?'':(string)($input['image']??$config['monsters'][$editingId]['image']??'');
        if($image!==''&&!preg_match('~^/media\?file=[a-f0-9]{32}\.(?:png|jpe?g|webp|gif)$~D',$image))throw new RuntimeException('몬스터 이미지 파일을 확인해 주세요.');
        $entry['image']=$image;
        $regions = array_values(
            array_unique(
                array_map("intval", (array) ($input["regions"] ?? [])),
            ),
        );
        $available = array_map(
            "intval",
            array_column(namyu_explore_regions(true), "id"),
        );
        if (array_diff($regions, $available) !== []) {
            throw new RuntimeException("출현 지역을 확인해 주세요.");
        }
        $entry["regions"] = $regions;
        $entry += [
            "hp" => max(1, min(1000, (int) ($input["hp"] ?? 30))),
            "attack" => max(1, min(100, (int) ($input["attack"] ?? 8))),
            "reward" => max(0, min(100000, (int) ($input["reward"] ?? 0))),
        ];
        $entry += [
            "defense" => max(0, min(1000, (int) ($input["defense"] ?? 0))),
            "agility" => max(0, min(1000, (int) ($input["agility"] ?? 0))),
            "rewardItem" => max(0, (int) ($input["rewardItem"] ?? 0)),
            "rewardQuantity" => max(
                1,
                min(999, (int) ($input["rewardQuantity"] ?? 1)),
            ),
            "dropRate" => max(0, min(100, (int) ($input["dropRate"] ?? 100))),
        ];
        if ($entry["rewardItem"] && namyu_item($entry["rewardItem"]) === null) {
            throw new RuntimeException("공개된 보상 아이템을 선택해 주세요.");
        }
    } else {
        $region = (int) ($input["region"] ?? 0);
        $stmt = namyu_db()->prepare(
            'SELECT id FROM explore_regions WHERE id=? AND status="published"',
        );
        $stmt->execute([$region]);
        if (!$stmt->fetchColumn()) {
            throw new RuntimeException("공개된 탐색 지역을 선택해 주세요.");
        }
        $item = max(0, (int) ($input["rewardItem"] ?? 0));
        if ($item > 0 && namyu_item($item) === null) {
            throw new RuntimeException("공개된 보상 아이템을 선택해 주세요.");
        }
        $failMonster = (string) ($input["failMonster"] ?? "");
        if (
            $failMonster !== "" &&
            (!isset($config["monsters"][$failMonster]) ||
                !in_array($region, $config["monsters"][$failMonster]["regions"] ?? [], true))
        ) {
            throw new RuntimeException("이 지역에 연결된 몬스터를 선택해 주세요.");
        }
        // 횟수·성공률·보상·함정은 파티 출정 조사에만 적용된다.
        $entry += [
            "region" => $region,
            "text" => mb_substr(trim((string) ($input["text"] ?? "")), 0, 2000),
            "uses" => max(0, min(99, (int) ($input["uses"] ?? 1))),
            "successRate" => max(0, min(100, (int) ($input["successRate"] ?? 100))),
            "reward" => max(0, min(1000000, (int) ($input["reward"] ?? 0))),
            "rewardItem" => $item,
            "rewardQuantity" => max(1, min(999, (int) ($input["rewardQuantity"] ?? 1))),
            "failText" => mb_substr(trim((string) ($input["failText"] ?? "")), 0, 2000),
            "trapDamage" => max(0, min(10000, (int) ($input["trapDamage"] ?? 0))),
            "failMonster" => $failMonster,
        ];
    }
    $config[$kind][$id] = $entry;
    namyu_db()
        ->prepare(
            "INSERT INTO settings (`key`,value_json) VALUES (?,?) ON DUPLICATE KEY UPDATE value_json=VALUES(value_json)",
        )
        ->execute([
            "adventure",
            json_encode($config, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ]);
}

function namyu_adventure_action(
    int $user,
    string $action,
    string $id,
    int $revision,
    bool $encounter = false,
): string {
    $db = namyu_db();
    $ownsTransaction = !$db->inTransaction();
    if ($ownsTransaction) {
        $db->beginTransaction();
    }
    try {
        $lock = $db->prepare(
            "SELECT id FROM users WHERE id=? AND active=1 FOR UPDATE",
        );
        $lock->execute([$user]);
        if (!$lock->fetchColumn()) {
            throw new RuntimeException("로그인이 필요합니다.");
        }
        $state = namyu_adventure_state($user);
        if (($state["revision"] ?? 0) !== $revision) {
            throw new RuntimeException(
                "화면이 변경되었습니다. 새로고침 후 다시 시도해 주세요.",
            );
        }
        $config = namyu_adventure_config();
        $character = namyu_inventory_character($user);
        if ($character !== null) {
            $owned = $db->prepare(
                'SELECT id FROM characters WHERE id=? AND owner_id=? AND status="approved" FOR UPDATE',
            );
            $owned->execute([$character, $user]);
            if (!$owned->fetchColumn()) {
                throw new RuntimeException("캐릭터의 소유권을 확인해 주세요.");
            }
        }
        $message = "";
        if ($action === "craft") {
            $recipe = $config["recipes"][$id] ?? null;
            if (!$recipe) {
                throw new RuntimeException("조합법이 없습니다.");
            }
            foreach (
                array_unique([$recipe["material"], $recipe["result"]])
                as $item
            ) {
                $stmt = $db->prepare(
                    'SELECT id FROM economy_items WHERE id=? AND status="published"',
                );
                $stmt->execute([$item]);
                if (!$stmt->fetchColumn()) {
                    throw new RuntimeException("사용할 수 없는 아이템입니다.");
                }
            }
            if (!$character) {
                throw new RuntimeException("조합할 캐릭터를 선택해 주세요.");
            }
            $reserved = $db->prepare(
                "SELECT COUNT(*) FROM room_furniture WHERE character_id=? AND item_id=?",
            );
            $reserved->execute([$character, $recipe["material"]]);
            $stmt = $db->prepare(
                "SELECT quantity FROM character_inventory WHERE character_id=? AND item_id=? FOR UPDATE",
            );
            $stmt->execute([$character, $recipe["material"]]);
            if (
                (int) $stmt->fetchColumn() <
                $recipe["quantity"] + (int) $reserved->fetchColumn()
            ) {
                throw new RuntimeException(
                    "재료가 부족하거나 방에 배치된 물품입니다.",
                );
            }
            $success = random_int(1, 100) <= ($recipe["successRate"] ?? 100);
            if ($success || ($recipe["consumeOnFailure"] ?? true)) {
                $stmt = $db->prepare(
                    "UPDATE character_inventory SET quantity=quantity-? WHERE character_id=? AND item_id=? AND quantity>=?",
                );
                $stmt->execute([
                    $recipe["quantity"],
                    $character,
                    $recipe["material"],
                    $recipe["quantity"],
                ]);
            }
            if ($success) {
                namyu_character_add_inventory(
                    $character,
                    $recipe["result"],
                    $recipe["output"],
                );
            }
            namyu_economy_log(
                $user,
                $character,
                "craft",
                $recipe["result"],
                $success ? $recipe["output"] : 0,
                0,
                [
                    "name" => $recipe["name"],
                    "success" => $success,
                    "material" => $recipe["material"],
                    "consumed" =>
                        $success || ($recipe["consumeOnFailure"] ?? true)
                            ? $recipe["quantity"]
                            : 0,
                ],
            );
            $message =
                $recipe["name"] .
                ($success ? " 조합 성공!" : " 조합 실패.") .
                (!$success
                    ? ($recipe["consumeOnFailure"] ?? true
                        ? " 재료를 소모했습니다."
                        : " 재료를 보존했습니다.")
                    : "");
        } elseif ($action === "investigate") {
            $clue = $config["clues"][$id] ?? null;
            if (
                $clue !== null &&
                (int) ($_POST["region_id"] ?? 0) > 0 &&
                (int) $_POST["region_id"] !== (int) $clue["region"]
            ) {
                throw new RuntimeException("이 지역의 조사 지점이 아닙니다.");
            }
            if (!$clue) {
                throw new RuntimeException("조사 지점이 없습니다.");
            }
            $stmt = $db->prepare(
                'SELECT id FROM explore_regions WHERE id=? AND status="published"',
            );
            $stmt->execute([$clue["region"]]);
            if (!$stmt->fetchColumn()) {
                throw new RuntimeException("비공개 지역입니다.");
            }
            $state["discovered"][$id] = true;
            $message = $clue["text"];
        } elseif ($action === "start") {
            if (($state["battle"]["status"] ?? "") === "active") {
                throw new RuntimeException(
                    "진행 중인 전투를 먼저 마쳐 주세요.",
                );
            }
            if (time() - ($state["endedAt"] ?? 0) < 3) {
                throw new RuntimeException("잠시 후 다시 도전해 주세요.");
            }
            $encounterData = namyu_encounter($config, $id);
            if ($encounterData === null) {
                throw new RuntimeException("몬스터가 없습니다.");
            }
            $regionId = max(0, (int) ($_POST["region_id"] ?? 0));
            $region = null;
            if ($regionId > 0) {
                foreach (namyu_explore_regions() as $candidate) {
                    if ((int) $candidate["id"] === $regionId) {
                        $region = $candidate;
                    }
                }
                if (!$region) {
                    throw new RuntimeException(
                        "공개된 맵 지역을 선택해 주세요.",
                    );
                }
            }
            if (
                ($regionId > 0 || !empty($encounterData["regions"])) &&
                !in_array($regionId, $encounterData["regions"], true)
            ) {
                throw new RuntimeException(
                    "이 지역에는 해당 몬스터가 출현하지 않습니다.",
                );
            }
            if (!$encounter || $regionId < 1) {
                throw new RuntimeException(
                    "전투는 탐색 중 몬스터와 조우하면 시작됩니다.",
                );
            }
            if (!$character) {
                throw new RuntimeException("전투할 캐릭터를 선택해 주세요.");
            }
            if (namyu_party_busy_character($character)) {
                throw new RuntimeException(
                    "파티 출정 중인 캐릭터는 개인 전투를 시작할 수 없습니다.",
                );
            }
            $owned = $db->prepare(
                'SELECT id FROM characters WHERE id=? AND owner_id=? AND status="approved" FOR UPDATE',
            );
            $owned->execute([$character, $user]);
            if (!$owned->fetchColumn()) {
                throw new RuntimeException("캐릭터를 확인해 주세요.");
            }
            $values = namyu_battle_stat_values($character);
            $stats = namyu_resource_stats($character, $config);
            $gear = namyu_character_gear($character, $config);
            foreach (["attack", "defense", "agility"] as $field) {
                $stats[$field] = (int) ($stats[$field] ?? 0) + (int) round($gear["passive"][$field] ?? 0);
            }
            $resources = namyu_character_resources($character, $stats);
            foreach (["hp", "mp"] as $resource) {
                if ($config["recover"][$resource] ?? true) {
                    $resources[$resource] = $stats[$resource];
                }
            }
            if ($resources["hp"] === 0) {
                throw new RuntimeException(
                    "체력이 0입니다. 회복 아이템을 사용한 뒤 전투를 시작해 주세요.",
                );
            }
            namyu_store_character_resources(
                $character,
                $resources["hp"],
                $resources["mp"],
                $stats,
            );
            $state["battle"] = [
                "character" => $character,
                "region" => $regionId,
                "regionName" => $region["name"] ?? "자유 전투",
                "stats" => $stats,
                "values" => $values,
                "skills" => namyu_character_skills($character, $config),
                "gear" => $gear,
                "encounterName" => $encounterData["name"],
                "enemies" => $encounterData["enemies"],
                "hp" => $resources["hp"],
                "mp" => $resources["mp"],
                "status" => "active",
                "turn" => 0,
            ];
            $message = $encounterData["name"] . " 전투 시작!" . (count($encounterData["enemies"]) > 1 ? " 적 " . count($encounterData["enemies"]) . "마리" : "");
        } elseif (
            in_array(
                $action,
                ["attack", "defend", "skill", "item", "abandon", "gear"],
                true,
            )
        ) {
            $battle = $state["battle"] ?? [];
            if (($battle["status"] ?? "") !== "active") {
                throw new RuntimeException("진행 중인 전투가 없습니다.");
            }
            $character = (int) ($battle["character"] ?? 0);
            $owned = $db->prepare(
                'SELECT id FROM characters WHERE id=? AND owner_id=? AND status="approved" FOR UPDATE',
            );
            $owned->execute([$character, $user]);
            if (!$owned->fetchColumn()) {
                throw new RuntimeException(
                    "전투 캐릭터의 승인 또는 소유권을 확인해 주세요.",
                );
            }
            $battle = namyu_battle_normalize($battle);
            $message = namyu_solo_battle_turn($battle, $action, $id, max(0, (int) ($_POST["target"] ?? 0)), $user, $character, $config);
            if ($battle["status"] !== "active") {
                if ($battle["hp"] <= 0) {
                    $battle["hp"] = 0;
                    $battle["exitReason"] = "hp_zero";
                    $message .= " 체력 0으로 전투에서 이탈했습니다.";
                }
                $state["endedAt"] = time();
            }
            $state["battle"] = $battle;
            namyu_store_character_resources(
                $character,
                $battle["hp"],
                $battle["mp"],
                $battle["stats"],
            );
        } elseif ($action === "dismiss") {
            if (($state["battle"]["status"] ?? "") === "active") {
                throw new RuntimeException("진행 중인 전투는 끝내거나 퇴장해야 닫을 수 있습니다.");
            }
            unset($state["battle"], $state["message"]);
        } else {
            throw new RuntimeException("지원하지 않는 행동입니다.");
        }
        $state["revision"] = $revision + 1;
        $state["message"] = $message;
        $db->prepare(
            "INSERT INTO adventure_states(user_id,document_json) VALUES (?,?) ON DUPLICATE KEY UPDATE document_json=VALUES(document_json)",
        )->execute([
            $user,
            json_encode($state, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ]);
        if ($ownsTransaction) {
            $db->commit();
        }
        return $message;
    } catch (Throwable $error) {
        if ($ownsTransaction && $db->inTransaction()) {
            $db->rollBack();
        }
        throw $error;
    }
}
