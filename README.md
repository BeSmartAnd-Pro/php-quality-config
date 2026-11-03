# PHP Quality Config

Wspólne konfiguracje PHPCS, PHPStan i TwigCS dla projektów BeSmartAnd.Pro. PHP 8.4+.

## Instalacja

```sh
composer require --dev besmartand-pro/php-quality-config
```

Komendy uruchamiaj z katalogu głównego aplikacji.

## PHPCS

Sprawdzenie kodu:

```sh
php vendor/bin/phpcs --standard=vendor/besmartand-pro/php-quality-config/phpcs/phpcs.xml src/
```

Automatyczne poprawki:

```sh
php vendor/bin/phpcbf --standard=vendor/besmartand-pro/php-quality-config/phpcs/phpcs.xml src/
```

## PHPStan

Dodaj do `phpstan.neon`:

```neon
includes:
    - vendor/besmartand-pro/php-quality-config/phpstan/base.neon
```

```sh
php vendor/bin/phpstan analyse
```

## TwigCS

```sh
php vendor/bin/twigcs --config vendor/besmartand-pro/php-quality-config/twigcs/.twig_cs.dist.php templates/
```
