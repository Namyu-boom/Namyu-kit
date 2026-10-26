<?php
declare(strict_types=1);

// 혼자 전투: 여러 마리 적(몬스터 무리), 민첩 순서, 회피, 크리티컬.
// 전투 상태는 adventure_states.battle 에 저장하며, 예전 단일 몬스터 형식은 읽을 때 변환한다.

function namyu_combat_rules(?array $config = null): array
{
    $combat = ($config ?? namyu_adventure_config())["combat"] ?? [];
    return [
        "critRate" => max(0, min(100, (float) ($combat["critRate"] ?? 5))),
        "critMultiplier" => max(1, min(5, (float) ($combat["critMultiplier"] ?? 1.5))),
        "evasionPerAgility" => max(0, min(10, (float) ($combat["evasionPerAgility"] ?? 0.5))),
        "evasionMax" => max(0, min(90, (float) ($combat["evasionMax"] ?? 40))),
        "exitPenalty" => max(0, min(100, (float) ($combat["exitPenalty"] ?? 10))),
        "exitPenaltyMode" => ($combat["exitPenaltyMode"] ?? "percent") === "fixed" ? "fixed" : "percent",
        "exitPenaltyFixed" => max(0, min(10000, (int) ($combat["exitPenaltyFixed"] ?? 10))),
    ];
}

// 퇴장 시 잃는 체력: 최대 체력의 비율(%) 또는 지정한 양.
function namyu_exit_penalty(int $maxHp, array $rules): int
{
    return $rules["exitPenaltyMode"] === "fixed"
        ? $rules["exitPenaltyFixed"]
        : (int) ceil($maxHp * $rules["exitPenalty"] / 100);
}

function namyu_evasion_rate(int $agility, array $rules): float
{
    return min($rules["evasionMax"], max(0, $agility) * $rules["evasionPerAgility"]);
}

// 확률(%) 판정. 소수점 확률도 다루기 위해 0.01% 단위로 굴린다.
function namyu_roll_percent(float $percent): bool
{
    return random_int(1, 10000) <= (int) round($percent * 100);
}

function namyu_enemy_from_monster(string $id, array $monster, string $suffix = ""): array
{
    return [
        "key" => $id,
        "name" => $monster["name"] . $suffix,
        "image" => (string) ($monster["image"] ?? ""),
        "hp" => (int) $monster["hp"],
        "maxHp" => (int) $monster["hp"],
        "attack" => (int) $monster["attack"],
        "defense" => (int) ($monster["defense"] ?? 0),
        "agility" => (int) ($monster["agility"] ?? 0),
        "reward" => (int) ($monster["reward"] ?? 0),
        "rewardItem" => (int) ($monster["rewardItem"] ?? 0),
        "rewardQuantity" => (int) ($monster["rewardQuantity"] ?? 1),
        "dropRate" => (int) ($monster["dropRate"] ?? 100),
    ];
}

// 조우 대상: 몬스터 id 또는 "group:무리id". 없으면 null.
function namyu_encounter(array $config, string $id): ?array
{
    if (str_starts_with($id, "group:")) {
        $group = $config["groups"][substr($id, 6)] ?? null;
        if ($group === null) {
            return null;
        }
        $enemies = [];
        foreach ($group["members"] ?? [] as $member) {
            $monster = $config["monsters"][$member["monster"]] ?? null;
            if ($monster === null) {
                continue;
            }
            $count = max(1, min(5, (int) $member["count"]));
            for ($i = 0; $i < $count; $i++) {
                $enemies[] = namyu_enemy_from_monster($member["monster"], $monster, $count > 1 ? " " . chr(65 + $i) : "");
            }
        }
        return $enemies === [] ? null : ["name" => $group["name"], "regions" => $group["regions"] ?? [], "enemies" => array_slice($enemies, 0, 10)];
    }
    $monster = $config["monsters"][$id] ?? null;
    return $monster === null ? null : ["name" => $monster["name"], "regions" => $monster["regions"] ?? [], "enemies" => [namyu_enemy_from_monster($id, $monster)]];
}

function namyu_battle_normalize(array $battle): array
{
    if (!isset($battle["enemies"]) && isset($battle["monster"])) {
        $enemy = namyu_enemy_from_monster("", $battle["monster"]);
        $enemy["hp"] = (int) ($battle["enemyHp"] ?? $enemy["hp"]);
        $battle["enemies"] = [$enemy];
        $battle["encounterName"] = $battle["monster"]["name"];
    }
    return $battle;
}

// 한 턴 진행. 장착 스킬(액티브)은 턴 맨 앞에 발동하고 그 턴의 행동을 다 쓴다.
// 이후 플레이어와 살아 있는 적이 민첩 높은 순서로 한 번씩 행동한다(같으면 플레이어 먼저).
// 호출하는 쪽이 사용자·캐릭터 잠금과 트랜잭션을 잡고 있어야 한다.
function namyu_solo_battle_turn(array &$battle, string $action, string $id, int $target, int $user, int $character, array $config): string
{
    $rules = namyu_combat_rules($config);
    $passive = $battle["gear"]["passive"] ?? [];
    $battle["turn"]++;
    $turnNumber = $battle["turn"];
    if ($action === "abandon") {
        // 전투를 끝내지 않고 나가면 체력을 잃는다.
        $penalty = namyu_exit_penalty((int) $battle["stats"]["hp"], $rules);
        $battle["hp"] = max(0, $battle["hp"] - $penalty);
        $battle["status"] = "fled";
        return "전투를 마치지 않고 퇴장했습니다. 체력 -" . $penalty;
    }
    $lines = [];
    $skill = null;
    if ($action === "skill") {
        $skill = $battle["skills"][$id] ?? null;
        if (!$skill) {
            throw new RuntimeException("사용할 수 없는 스킬입니다.");
        }
        if (($battle["mp"] ?? 0) < $skill["manaCost"]) {
            throw new RuntimeException("마력이 부족합니다.");
        }
        if ($battle["hp"] <= (int) ($skill["healthCost"] ?? 0)) {
            throw new RuntimeException("체력이 부족합니다.");
        }
        $battle["hp"] -= (int) ($skill["healthCost"] ?? 0);
        $battle["mp"] -= $skill["manaCost"];
    }
    $pickTarget = static function () use (&$battle, $target): ?int {
        if (($battle["enemies"][$target]["hp"] ?? 0) > 0) {
            return $target;
        }
        foreach ($battle["enemies"] as $index => $enemy) {
            if ($enemy["hp"] > 0) {
                return $index;
            }
        }
        return null;
    };
    $has = static fn(array $enemy, string $effect): bool => ($enemy["effects"][$effect]["until"] ?? 0) >= $turnNumber;
    $sureEvade = false;
    if ($action === "gear") {
        $gear = $battle["gear"]["actives"][$id] ?? null;
        if ($gear === null) {
            throw new RuntimeException("장착하지 않은 스킬입니다.");
        }
        if ($gear["costType"] === "uses") {
            if ((int) $gear["usesLeft"] < 1) {
                throw new RuntimeException("이번 전투에서 더 쓸 수 없습니다.");
            }
            $battle["gear"]["actives"][$id]["usesLeft"]--;
        } else {
            if (($battle["mp"] ?? 0) < $gear["cost"]) {
                throw new RuntimeException("마력이 부족합니다.");
            }
            $battle["mp"] -= $gear["cost"];
        }
        $effect = $gear["effect"];
        if ($effect === "flee") {
            $battle["status"] = "fled";
            return $gear["name"] . " → 체력 손실 없이 전투에서 빠져나왔습니다.";
        }
        if ($effect === "sureCrit") {
            $battle["buffs"]["sureCrit"] = true;
            $lines[] = $gear["name"] . " → 다음 공격은 반드시 치명타";
        } elseif ($effect === "sureEvade") {
            $sureEvade = true;
            $lines[] = $gear["name"] . " → 이번 턴 모든 공격 회피";
        } else {
            $targets = $gear["target"] === "all"
                ? array_keys(array_filter($battle["enemies"], static fn(array $enemy): bool => $enemy["hp"] > 0))
                : array_filter([$pickTarget()], static fn($index): bool => $index !== null);
            foreach ($targets as $index) {
                // 적 회피 저하는 이번 턴과 다음 턴(공격할 턴)까지, 나머지는 이번 턴만.
                $battle["enemies"][$index]["effects"][$effect] = ["value" => $gear["value"], "until" => $turnNumber + ($effect === "evasionDown" ? 1 : 0)];
            }
            $label = ["evasionDown" => "회피율 -" . $gear["value"] . "%p", "redirect" => "공격 대상 혼란", "attackDown" => "공격력 -" . $gear["value"] . "%", "skip" => "이번 턴 행동 불가"][$effect] ?? "";
            $names = array_map(static fn(int $index): string => $battle["enemies"][$index]["name"], $targets);
            $lines[] = $gear["name"] . " → " . ($names ? implode(", ", $names) : "대상 없음") . " " . $label;
        }
    }
    $order = [["side" => "player", "agility" => (int) ($battle["stats"]["agility"] ?? 0), "index" => -1]];
    foreach ($battle["enemies"] as $index => $enemy) {
        if ($enemy["hp"] > 0) {
            $order[] = ["side" => "enemy", "agility" => $enemy["agility"], "index" => $index];
        }
    }
    usort($order, static fn(array $a, array $b): int => $b["agility"] <=> $a["agility"] ?: $a["index"] <=> $b["index"]);
    $playerCritRate = min(100, $rules["critRate"] + (float) ($passive["critRate"] ?? 0));
    $playerCritMultiplier = $rules["critMultiplier"] + (float) ($passive["critDamage"] ?? 0) / 100;
    // 공격 판정: 회피 → 피해 계산 → 크리티컬.
    $strike = static function (int $base, int $defense, float $evasion, float $critRate, float $critMultiplier, bool $minimumOne, bool $forceCrit = false): array {
        if (namyu_roll_percent($evasion)) {
            return ["missed" => true, "damage" => 0, "crit" => false];
        }
        $damage = max($minimumOne ? 1 : 0, $base - $defense);
        $crit = $damage > 0 && ($forceCrit || namyu_roll_percent($critRate));
        return ["missed" => false, "damage" => $crit ? (int) floor($damage * $critMultiplier) : $damage, "crit" => $crit];
    };
    $describe = static fn(array $hit, string $who, string $whom): string => $hit["missed"]
        ? $who . "의 공격 → " . $whom . " 회피!"
        : $who . "의 공격 → " . $whom . " " . $hit["damage"] . " 피해" . ($hit["crit"] ? " (치명타!)" : "");
    $hitEnemy = static function (int $index, int $base, bool $minimumOne, string $prefix) use (&$battle, &$lines, $strike, $describe, $has, $rules, $playerCritRate, $playerCritMultiplier): void {
        $enemy = &$battle["enemies"][$index];
        $evasion = namyu_evasion_rate($enemy["agility"], $rules);
        if ($has($enemy, "evasionDown")) {
            $evasion = max(0, $evasion - (float) $enemy["effects"]["evasionDown"]["value"]);
        }
        $forceCrit = !empty($battle["buffs"]["sureCrit"]);
        $hit = $strike($base, $enemy["defense"], $evasion, $playerCritRate, $playerCritMultiplier, $minimumOne, $forceCrit);
        if ($forceCrit && $hit["crit"]) {
            unset($battle["buffs"]["sureCrit"]);
        }
        $enemy["hp"] = max(0, $enemy["hp"] - $hit["damage"]);
        $lines[] = $prefix . $describe($hit, "나", $enemy["name"]) . ($enemy["hp"] === 0 ? " · " . $enemy["name"] . " 쓰러짐" : "");
        unset($enemy);
    };
    foreach ($order as $turn) {
        if ($battle["hp"] <= 0) {
            break;
        }
        if ($turn["side"] === "player") {
            if ($action === "gear") {
                continue;
            }
            if ($action === "item") {
                $effect = namyu_consume_resource_item($user, $character, (int) $id, 1, $battle, $battle["stats"]);
                if (isset($effect["stats"])) {
                    // 아이템이 스탯을 다시 계산하면 장착 패시브 보너스를 다시 더한다.
                    foreach (["attack", "defense", "agility"] as $field) {
                        $effect["stats"][$field] = (int) ($effect["stats"][$field] ?? 0) + (int) round($passive[$field] ?? 0);
                    }
                    $battle["stats"] = $effect["stats"];
                }
                $battle["values"] = $effect["values"] ?? $battle["values"];
                $battle["hp"] = $effect["hp"];
                $battle["mp"] = $effect["mp"];
                $lines[] = $effect["message"];
            } elseif ($action === "defend") {
                $lines[] = "방어 태세";
            } elseif ($skill !== null) {
                $rolled = namyu_battle_formula($skill["formula"], $battle["values"] ?? [], $skill["stat"]);
                if ($skill["effect"] === "heal") {
                    $before = $battle["hp"];
                    $battle["hp"] = min($battle["stats"]["hp"], $battle["hp"] + $rolled);
                    $lines[] = $skill["name"] . " → 체력 " . ($battle["hp"] - $before) . " 회복";
                } elseif (($index = $pickTarget()) !== null) {
                    $hitEnemy($index, $rolled, false, $skill["name"] . " · ");
                }
            } elseif (($index = $pickTarget()) !== null) {
                $hitEnemy($index, (int) ($battle["stats"]["attack"] ?? 12) + random_int(-2, 2), true, "");
            }
            continue;
        }
        $enemy = $battle["enemies"][$turn["index"]];
        if ($enemy["hp"] <= 0) {
            continue;
        }
        if ($has($enemy, "skip")) {
            $lines[] = $enemy["name"] . " 행동 불가";
            continue;
        }
        $power = $enemy["attack"] + random_int(-2, 2);
        if ($has($enemy, "attackDown")) {
            $power = (int) floor($power * max(0, 100 - (float) $enemy["effects"]["attackDown"]["value"]) / 100);
        }
        if ($has($enemy, "redirect")) {
            // 혼란: 다른 적을 공격한다. 다른 적이 없으면 자기 자신을 공격한다.
            $others = array_keys(array_filter($battle["enemies"], static fn(array $other, $index): bool => $other["hp"] > 0 && $index !== $turn["index"], ARRAY_FILTER_USE_BOTH));
            $victim = $others !== [] ? $others[array_rand($others)] : $turn["index"];
            $damage = max(1, $power - $battle["enemies"][$victim]["defense"]);
            $battle["enemies"][$victim]["hp"] = max(0, $battle["enemies"][$victim]["hp"] - $damage);
            $lines[] = $enemy["name"] . " 혼란! → " . $battle["enemies"][$victim]["name"] . " " . $damage . " 피해" . ($battle["enemies"][$victim]["hp"] === 0 ? " · " . $battle["enemies"][$victim]["name"] . " 쓰러짐" : "");
            continue;
        }
        $hit = $sureEvade
            ? ["missed" => true, "damage" => 0, "crit" => false]
            : $strike($power, (int) ($battle["stats"]["defense"] ?? 0), namyu_evasion_rate((int) ($battle["stats"]["agility"] ?? 0), $rules), $rules["critRate"], $rules["critMultiplier"], true);
        if (!$hit["missed"]) {
            $guard = min(90, (float) ($passive["guard"] ?? 0));
            if ($guard > 0) {
                $hit["damage"] = max(1, (int) ceil($hit["damage"] * (100 - $guard) / 100));
            }
            if ($action === "defend") {
                $hit["damage"] = max(1, (int) ceil($hit["damage"] / 3));
            }
        }
        $battle["hp"] = max(0, $battle["hp"] - $hit["damage"]);
        $lines[] = $describe($hit, $enemy["name"], "나");
    }
    $alive = array_filter($battle["enemies"], static fn(array $enemy): bool => $enemy["hp"] > 0);
    if ($alive === []) {
        $battle["status"] = "won";
        $lines[] = "승리! " . namyu_solo_battle_reward($battle, $user, $character);
    } elseif ($battle["hp"] <= 0) {
        $battle["hp"] = 0;
        $battle["status"] = "lost";
        $lines[] = "체력이 0이 되어 전투가 끝났습니다.";
    } elseif ($battle["turn"] >= 100) {
        $battle["status"] = "lost";
        $lines[] = "100턴이 지나 전투가 끝났습니다.";
    }
    return implode(" · ", $lines);
}

// 쓰러뜨린 적마다 재화를 더하고, 아이템은 적마다 따로 획득 판정한다(장착한 드랍 확률 보너스 포함).
function namyu_solo_battle_reward(array $battle, int $user, int $character): string
{
    $total = 0;
    $drops = [];
    $bonus = (float) ($battle["gear"]["passive"]["dropRate"] ?? 0);
    foreach ($battle["enemies"] as $enemy) {
        $total += $enemy["reward"];
        $drop = $enemy["rewardItem"] > 0 && namyu_roll_percent(min(100, $enemy["dropRate"] + $bonus)) && namyu_item($enemy["rewardItem"]) !== null;
        if ($drop) {
            namyu_character_add_inventory($character, $enemy["rewardItem"], $enemy["rewardQuantity"]);
            $drops[] = (namyu_item($enemy["rewardItem"])["name"] ?? "아이템") . " ×" . $enemy["rewardQuantity"];
        }
        namyu_economy_log($user, $character, "battle", $drop ? $enemy["rewardItem"] : 0, $drop ? $enemy["rewardQuantity"] : 0, $enemy["reward"], ["name" => $enemy["name"], "encounter" => $battle["encounterName"] ?? ""]);
    }
    namyu_credit_wallet($user, $total);
    return "보상 " . $total . ($drops ? " · 아이템 " . implode(", ", $drops) : "");
}
