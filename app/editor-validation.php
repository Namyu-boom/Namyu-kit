<?php
declare(strict_types=1);
function namyu_valid_numeric_fields(array $values, array $limits): bool
{
    foreach ($limits as $field => [$min, $max]) {
        if (!array_key_exists($field, $values)) {
            continue;
        }
        $value = $values[$field];
        if (
            is_bool($value) ||
            !is_scalar($value) ||
            !is_numeric($value) ||
            !is_finite((float) $value) ||
            (float) $value < $min ||
            (float) $value > $max
        ) {
            return false;
        }
    }
    return true;
}
function namyu_valid_editor_numbers(array $input): bool
{
    $geometry = [
        "x" => [-2000, 4000],
        "y" => [0, 20000],
        "width" => [1, 10000],
        "height" => [1, 20000],
        "zIndex" => [-100, 1000],
    ];
    $style = [
        "fontSize" => [10, 160],
        "lineHeight" => [1, 10000],
        "letterSpacing" => [-20, 100],
        "borderRadius" => [0, 200],
        "borderWidth" => [0, 30],
    ];
    foreach (["canvas", "mobile", "tablet"] as $device) {
        $settings = $input[$device] ?? [];
        if (!is_array($settings)) {
            return false;
        }
        if (
            !namyu_valid_numeric_fields($settings, [
                "width" => [
                    $device === "mobile" ? 1 : ($device === "tablet" ? 1 : 720),
                    2560,
                ],
                "height" => [$device === "mobile" ? 400 : 480, 20000],
            ])
        ) {
            return false;
        }
        if ($device !== "canvas") {
            foreach ($settings["blocks"] ?? [] as $layout) {
                if (
                    !is_array($layout) ||
                    !namyu_valid_numeric_fields($layout, $geometry + $style)
                ) {
                    return false;
                }
            };
        }
    }
    foreach ($input["blocks"] as $block) {
        if (
            !is_array($block) ||
            !namyu_valid_numeric_fields($block, $geometry)
        ) {
            return false;
        }
        foreach (
            [
                "style" => $style,
                "effect" => [
                    "duration" => [100, 30000],
                    "delay" => [0, 30000],
                    "distance" => [0, 500],
                ],
                "hover" => ["duration" => [50, 5000], "distance" => [0, 100]],
            ]
            as $part => $limits
        ) {
            $values = $block[$part] ?? [];
            if (
                !is_array($values) ||
                !namyu_valid_numeric_fields($values, $limits)
            ) {
                return false;
            }
        }
    }
    foreach ($input["tokens"] ?? [] as $token) {
        if (
            !is_array($token) ||
            !namyu_valid_numeric_fields(
                is_array($token["style"] ?? null) ? $token["style"] : [],
                $style,
            )
        ) {
            return false;
        }
    }
    return true;
}
