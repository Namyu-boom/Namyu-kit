<?php
declare(strict_types=1);

function namyu_save_region_icon(int $region, string $image, int $size): void
{
    if (
        $size < 16 ||
        $size > 160 ||
        ($image !== "" &&
            !preg_match(
                '~^/media\?file=[a-f0-9]{32}\.(?:png|jpe?g|webp|gif)$~D',
                $image,
            ))
    ) {
        throw new RuntimeException("지역 아이콘은 16~160px로 설정해 주세요.");
    }
    $config = namyu_adventure_config();
    $config["map"]["icons"][$region] = ["image" => $image, "size" => $size];
    namyu_db()
        ->prepare(
            "INSERT INTO settings (`key`,value_json) VALUES (?,?) ON DUPLICATE KEY UPDATE value_json=VALUES(value_json)",
        )
        ->execute([
            "adventure",
            json_encode($config, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ]);
}

function namyu_migrate_explore_results(): void
{
    $db = namyu_db();
    $version = "2026-10-15-regional-results";
    $check = $db->prepare("SELECT 1 FROM schema_migrations WHERE version=?");
    $check->execute([$version]);
    if ($check->fetchColumn()) {
        return;
    }
    $db->beginTransaction();
    try {
        $db->exec(
            'INSERT IGNORE INTO settings (`key`,value_json) VALUES ("adventure","{}")',
        );
        $raw = $db
            ->query(
                'SELECT value_json FROM settings WHERE `key`="adventure" FOR UPDATE',
            )
            ->fetchColumn();
        $config = json_decode((string) $raw, true) ?: [];
        $check->execute([$version]);
        if ($check->fetchColumn()) {
            $db->commit();
            return;
        }
        foreach (namyu_explore_regions(true) as $region) {
            if (
                array_filter(
                    $config["outcomes"] ?? [],
                    static fn(array $entry): bool => (int) $entry["region"] ===
                        (int) $region["id"],
                )
            ) {
                continue;
            }
            if (
                (int) $region["rewardItemId"] <= 0 &&
                (int) ($region["rewardCurrency"] ?? 0) <= 0
            ) {
                continue;
            }
            $config["outcomes"][bin2hex(random_bytes(8))] = [
                "name" => $region["name"] . " 탐색 결과",
                "region" => (int) $region["id"],
                "text" => "탐색 중 물건을 발견했습니다.",
                "weight" => 1,
                "rewardItem" => (int) $region["rewardItemId"],
                "rewardQuantity" => max(1, (int) $region["rewardQuantity"]),
                "reward" => (int) ($region["rewardCurrency"] ?? 0),
                "monster" => "",
            ];
        }
        $db->prepare(
            'UPDATE settings SET value_json=? WHERE `key`="adventure"',
        )->execute([
            json_encode($config, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ]);
        $db->prepare(
            "INSERT INTO schema_migrations(version) VALUES (?)",
        )->execute([$version]);
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $error;
    }
}

function namyu_select_explore_result(array $outcomes, ?int $roll = null): array
{
    $total = array_sum(array_column($outcomes, "weight"));
    if ($total < 1) {
        throw new RuntimeException("탐색 결과를 등록해 주세요.");
    }
    $roll ??= random_int(1, $total);
    if ($roll < 1 || $roll > $total) {
        throw new RuntimeException("추첨 범위를 확인해 주세요.");
    }
    foreach ($outcomes as $entry) {
        $roll -= $entry["weight"];
        if ($roll <= 0) {
            return $entry;
        }
    }
    throw new RuntimeException("탐색 결과 설정을 확인해 주세요.");
}

// 지역 규칙: 챕터 이름, 전투 확률(%). 전투 확률이 null이면 탐색 결과의 몬스터 연결을 그대로 따른다.
function namyu_region_rules(array $config, int $region): array
{
    $rules = $config["regionRules"][$region] ?? [];
    return [
        "chapter" => (string) ($rules["chapter"] ?? ""),
        "battleRate" => isset($rules["battleRate"]) && $rules["battleRate"] !== null ? max(0, min(100, (int) $rules["battleRate"])) : null,
    ];
}

// 지역에서 실제로 만날 수 있는 몬스터·무리 id 목록. 삭제된 몬스터만 남은 무리는 뺀다.
function namyu_region_encounters(array $config, int $region, bool $allowGroups): array
{
    $list = [];
    foreach ($config["monsters"] ?? [] as $id => $monster) {
        if (in_array($region, $monster["regions"] ?? [], true)) {
            $list[] = (string) $id;
        }
    }
    if ($allowGroups) {
        foreach ($config["groups"] ?? [] as $id => $group) {
            if (in_array($region, $group["regions"] ?? [], true) && namyu_encounter($config, "group:" . $id) !== null) {
                $list[] = "group:" . $id;
            }
        }
    }
    return $list;
}

// 탐색할 수 있는 지역인지: 탐색 결과가 있거나, 전투 확률이 있고 만날 몬스터가 있어야 한다.
function namyu_region_explorable(array $config, int $region): bool
{
    foreach ($config["outcomes"] ?? [] as $entry) {
        if ((int) $entry["region"] === $region) {
            return true;
        }
    }
    return (int) namyu_region_rules($config, $region)["battleRate"] > 0 && namyu_region_encounters($config, $region, true) !== [];
}

// 탐색 1회 결과를 뽑는다. $checkOnly면 뽑을 수 있는지만 확인한다.
function namyu_explore_pick(array $config, int $region, bool $checkOnly = false, bool $allowGroups = false): array
{
    $outcomes = array_filter(
        $config["outcomes"] ?? [],
        static fn(array $entry): bool => (int) $entry["region"] === $region,
    );
    $battleRate = namyu_region_rules($config, $region)["battleRate"];
    if ($battleRate === null) {
        if (!$outcomes) {
            throw new RuntimeException("이 지역에는 등록된 탐색 결과가 없습니다.");
        }
        return $checkOnly ? [] : namyu_select_explore_result($outcomes);
    }
    $monsters = namyu_region_encounters($config, $region, $allowGroups);
    if ($checkOnly) {
        return [];
    }
    if ($monsters !== [] && random_int(1, 100) <= $battleRate) {
        $monster = $monsters[array_rand($monsters)];
        return [
            "region" => $region,
            "name" => "몬스터 조우",
            "text" => (namyu_encounter($config, $monster)["name"] ?? "몬스터") . "이(가) 나타났다!",
            "weight" => 1,
            "monster" => $monster,
            "reward" => 0,
            "rewardItem" => 0,
            "rewardQuantity" => 0,
        ];
    }
    $peaceful = array_filter($outcomes, static fn(array $entry): bool => ($entry["monster"] ?? "") === "");
    if (!$peaceful) {
        return ["region" => $region, "name" => "조용한 탐색", "text" => "별다른 것을 찾지 못했습니다.", "weight" => 1, "monster" => "", "reward" => 0, "rewardItem" => 0, "rewardQuantity" => 0];
    }
    return namyu_select_explore_result($peaceful);
}

function namyu_explore_random_result(int $user, array $region): ?array
{
    $config = namyu_adventure_config();
    $state = namyu_adventure_state($user);
    if (($state["battle"]["status"] ?? "") === "active") {
        throw new RuntimeException("진행 중인 전투를 먼저 마쳐 주세요.");
    }
    try {
        $selected = namyu_explore_pick($config, (int) $region["id"], false, true);
    } catch (RuntimeException) {
        return null;
    }
    $character = namyu_inventory_character($user);
    if (!$character) {
        throw new RuntimeException("탐색할 캐릭터를 선택해 주세요.");
    }
    if ($selected["monster"] !== "") {
        $previous = $_POST["region_id"] ?? null;
        try {
            $_POST["region_id"] = $region["id"];
            namyu_adventure_action(
                $user,
                "start",
                $selected["monster"],
                (int) ($state["revision"] ?? 0),
                true,
            );
        } finally {
            if ($previous === null) {
                unset($_POST["region_id"]);
            } else {
                $_POST["region_id"] = $previous;
            }
        }
        $state = namyu_adventure_state($user);
    }
    if ($selected["rewardItem"] > 0) {
        if (namyu_item($selected["rewardItem"]) === null) {
            throw new RuntimeException(
                "결과 보상 아이템을 사용할 수 없습니다.",
            );
        }
        namyu_character_add_inventory(
            $character,
            $selected["rewardItem"],
            $selected["rewardQuantity"],
        );
    }
    namyu_credit_wallet($user, $selected["reward"]);
    $selected["regionName"] = $region["name"];
    $selected["createdAt"] = date(DATE_ATOM);
    $state["exploreResult"] = $selected;
    $state["revision"] = (int) ($state["revision"] ?? 0) + 1;
    namyu_db()
        ->prepare(
            "INSERT INTO adventure_states(user_id,document_json) VALUES (?,?) ON DUPLICATE KEY UPDATE document_json=VALUES(document_json)",
        )
        ->execute([
            $user,
            json_encode($state, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ]);
    return $selected;
}
