<?php
declare(strict_types=1);

function namyu_battle_formula(
    string $formula,
    array $values,
    string $selected,
    bool $roll = true,
): int {
    $formula = preg_replace("/\s+/u", "", $formula) ?? "";
    if ($formula === "" || strlen($formula) > 300) {
        throw new RuntimeException("계산식은 300바이트 이하로 입력해 주세요.");
    }
    $normalized = [];
    foreach ($values as $key => $value) {
        $normalized[preg_replace("/\s+/u", "", (string) $key)] = (int) $value;
    }
    $normalized["선택스탯"] =
        $normalized[preg_replace("/\s+/u", "", $selected)] ?? 0;
    $position = 0;
    $tokens = [];
    while ($position < strlen($formula)) {
        if (
            count($tokens) >= 128 ||
            !preg_match(
                "/\G(\{[^{}]{1,80}\}|[0-9]{1,3}d[0-9]{1,4}|[0-9]{1,6}|[()+*\-])/u",
                $formula,
                $match,
                0,
                $position,
            )
        ) {
            throw new RuntimeException(
                "계산식에는 스탯·주사위·숫자·+·-·*·괄호만 사용할 수 있습니다.",
            );
        }
        $tokens[] = $match[1];
        $position += strlen($match[0]);
    }
    $cursor = 0;
    $depth = 0;
    $bounded = static function (int $value): int {
        if (abs($value) > 1000000) {
            throw new RuntimeException("계산 결과의 크기 제한을 초과했습니다.");
        }
        return $value;
    };
    $expression = null;
    $factor = null;
    $factor = static function () use (
        &$factor,
        &$expression,
        &$cursor,
        &$depth,
        $tokens,
        $normalized,
        $roll,
        $bounded,
    ): int {
        if (++$depth > 16) {
            throw new RuntimeException("괄호가 너무 깊습니다.");
        }
        try {
            $token = $tokens[$cursor++] ?? "";
            if ($token === "+" || $token === "-") {
                return $bounded(($token === "-" ? -1 : 1) * $factor());
            }
            if ($token === "(") {
                $value = $expression();
                if (($tokens[$cursor++] ?? "") !== ")") {
                    throw new RuntimeException("괄호를 확인해 주세요.");
                }
                return $value;
            }
            if ($token === "" || in_array($token, [")", "*"], true)) {
                throw new RuntimeException("계산 항목을 확인해 주세요.");
            }
            if ($token[0] === "{") {
                $key = substr($token, 1, -1);
                if (!array_key_exists($key, $normalized)) {
                    throw new RuntimeException("등록되지 않은 스탯입니다.");
                }
                return max(-10000, min(10000, $normalized[$key]));
            }
            if (str_contains($token, "d")) {
                [$count, $sides] = array_map("intval", explode("d", $token));
                if ($count < 1 || $count > 20 || $sides < 1 || $sides > 1000) {
                    throw new RuntimeException(
                        "주사위는 1~20개, 면수는 1~1000만 가능합니다.",
                    );
                }
                $value = 0;
                for ($i = 0; $i < $count; $i++) {
                    $value += $roll ? random_int(1, $sides) : $sides;
                }
                return $value;
            }
            if (!ctype_digit($token)) {
                throw new RuntimeException("올바르지 않은 계산 항목입니다.");
            }
            return (int) $token;
        } finally {
            $depth--;
        }
    };
    $term = static function () use (&$cursor, $tokens, $factor, $bounded): int {
        $value = $factor();
        while (($tokens[$cursor] ?? "") === "*") {
            $cursor++;
            $value = $bounded($value * $factor());
        }
        return $value;
    };
    $expression = static function () use (
        &$cursor,
        $tokens,
        $term,
        $bounded,
    ): int {
        $value = $term();
        while (in_array($tokens[$cursor] ?? "", ["+", "-"], true)) {
            $operator = $tokens[$cursor++];
            $right = $term();
            $value = $bounded(
                $operator === "+" ? $value + $right : $value - $right,
            );
        }
        return $value;
    };
    $result = $expression();
    if ($cursor !== count($tokens)) {
        throw new RuntimeException("계산식의 연산자와 괄호를 확인해 주세요.");
    }
    return max(0, min(100000, $result));
}

function namyu_battle_stat_values(int $character): array
{
    $stored = namyu_character_field_values($character);
    $values = [];
    foreach (namyu_character_stats() as $stat) {
        $value = max(
            (int) ($stat["min"] ?? 0),
            min(
                (int) ($stat["max"] ?? 100),
                (int) ($stored[$stat["key"]] ??
                    ($stat["default"] ?? ($stat["min"] ?? 0))),
            ),
        );
        $values[$stat["key"]] = $value;
        $values[$stat["label"]] = $value;
    }
    return $values;
}
