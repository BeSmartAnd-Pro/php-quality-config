#!/bin/sh
set -eu

package_dir=$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd)
application_dir=$(pwd)
check_dir=$(mktemp -d)
trap 'rm -rf "$check_dir"' EXIT HUP INT TERM

sniffs=SlevomatCodingStandard.PHP.UselessParentheses,SlevomatCodingStandard.ControlStructures.BlockControlStructureSpacing,SlevomatCodingStandard.ControlStructures.JumpStatementsSpacing,SlevomatCodingStandard.Whitespaces.DuplicateSpaces

cat > "$check_dir/expected.php" <<'PHP'
<?php

declare(strict_types=1);

function readable(array $values): string
{
    if ($values === []) {
        return '';
    }

    $result = '';

    foreach ($values as $value) {
        $result .= $value;

        if ($value === '') {
            continue;
        } elseif ($value === 'stop') {
            break;
        } else {
            $result .= '.';
        }
    }

    for ($index = 0; $index < 2; $index++) {
        $result .= '.';
    }

    while (strlen($result) < 3) {
        $result .= '.';
    }

    do {
        $result .= '.';
    } while (strlen($result) < 4);

    switch ($result) {
        case '....':
            $result = 'empty';

            break;
        default:
            break;
    }

    try {
        $result .= new DateTimeImmutable()->format('Y');
    } catch (Exception $exception) {
        $result .= $exception->getMessage();
    } finally {
        $result .= '!';
    }

    return $result;
}

function fail(): never
{
    $message = 'failure';

    throw new RuntimeException($message);
}

function construct(string $className): object
{
    return new ($className)();
}

function spacing(string $short, string $longer): array
{
    // Keep  spaces in comments and strings.
    $a = 'keep  spaces';
    $longName = $short;
    $values = [
        'a' => $a,
        'longer' => $longName,
    ];
    $matched = match ($longer) {
        'a' => $short,
        default => $longer,
    };

    return [$values, $matched];
}
PHP

# Remove spacing and add redundant parentheses to create violations.
sed '/^$/d; s/new DateTimeImmutable()->/(new DateTimeImmutable())->/; s/\$a = /$a        = /; s/ => /      => /; s/string \$short/string    $short/; s/, string \$longer/,  string $longer/' \
    "$check_dir/expected.php" > "$check_dir/actual.php"

if php "$application_dir/vendor/bin/phpcs" --standard="$package_dir/phpcs/phpcs.xml" \
    --sniffs="$sniffs" --report=json "$check_dir/actual.php" > "$check_dir/report.json"; then
    echo 'Expected readability violations.' >&2
    exit 1
fi

php -r '
$report = json_decode(file_get_contents($argv[1]), true, 512, JSON_THROW_ON_ERROR);
$sources = [];
foreach ($report["files"] as $file) {
    foreach ($file["messages"] as $message) {
        $sources[] = $message["source"];
        if (!$message["fixable"]) {
            throw new RuntimeException("Expected a fixable violation: " . $message["source"]);
        }
    }
}
foreach ([
    "SlevomatCodingStandard.PHP.UselessParentheses.UselessParentheses",
    "SlevomatCodingStandard.Whitespaces.DuplicateSpaces.DuplicateSpaces",
    "SlevomatCodingStandard.ControlStructures.BlockControlStructureSpacing.IncorrectLinesCountBeforeControlStructure",
    "SlevomatCodingStandard.ControlStructures.JumpStatementsSpacing.IncorrectLinesCountBeforeControlStructure",
] as $source) {
    if (!in_array($source, $sources, true)) {
        throw new RuntimeException("Missing expected violation: " . $source);
    }
}
' "$check_dir/report.json"

status=0
php "$application_dir/vendor/bin/phpcbf" --standard="$package_dir/phpcs/phpcs.xml" \
    --sniffs="$sniffs" "$check_dir/actual.php" || status=$?
# PHPCBF returns 1 when all fixable violations have been corrected.
if [ "$status" -gt 1 ]; then
    exit "$status"
fi

php "$application_dir/vendor/bin/phpcs" --standard="$package_dir/phpcs/phpcs.xml" \
    --sniffs="$sniffs" "$check_dir/actual.php" "$check_dir/expected.php"
php -l "$check_dir/actual.php"

# Only spacing inside functions is controlled by these sniffs.
sed '/^$/d' "$check_dir/expected.php" > "$check_dir/expected-code.php"
sed '/^$/d' "$check_dir/actual.php" > "$check_dir/actual-code.php"
cmp "$check_dir/expected-code.php" "$check_dir/actual-code.php"

echo 'PHPCS readability detection, automatic fixes and valid syntax checks passed.'
