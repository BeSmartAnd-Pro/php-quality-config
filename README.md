# PHP Quality Config

Wspólne konfiguracje PHPCS, PHPStan i TwigCS dla projektów BeSmartAnd.Pro. PHP 8.4+, Composer 2.

## Instalacja

```sh
composer require --dev besmartand-pro/php-quality-config:^1.2
```

Przy pierwszej instalacji zezwól Composerowi na uruchamianie pluginów:

- `besmartand-pro/php-quality-config` — tworzy konfiguracje projektu;
- `dealerdirect/phpcodesniffer-composer-installer` — rejestruje standard Slevomata.

W środowisku nieinteraktywnym ustaw wcześniej w głównym `composer.json`:

```json
{
  "config": {
    "allow-plugins": {
      "besmartand-pro/php-quality-config": true,
      "dealerdirect/phpcodesniffer-composer-installer": true
    }
  }
}
```

Dopisz te wpisy do istniejącej konfiguracji, zachowując pozostałe pluginy.
Plugin działa również bez Symfony i Flex. Po instalacji tworzy w root aplikacji:

- `phpcs.xml` z odwołaniem do reguł PHPCS w paczce;
- `phpstan.neon` z odwołaniem do `phpstan/base.neon`.

Oba pliki obejmują istniejące przy instalacji katalogi `src/` i `tests/`.
Zacommituj je razem z `composer.json` i `composer.lock`. Reguły pozostają
w `vendor` i aktualizują się wraz z paczką; konfiguracje root należą do projektu.

Komendy uruchamiaj z katalogu głównego aplikacji:

```sh
php vendor/bin/phpcs
php vendor/bin/phpcbf
php vendor/bin/phpstan analyse
```

W IDE wskaż projektowy PHPCS i interpreter PHP, a jako standard wybierz plik
`phpcs.xml` lub automatyczne wykrywanie, jeśli integracja IDE je obsługuje.
Przy Dockerze interpreter i mapowanie ścieżek muszą wskazywać ten sam projekt.

## Istniejące projekty i aktualizacja z wersji sprzed 1.2

Wersja 1.2.0 zmienia typ paczki z `library` na `composer-plugin`. Przy aktualizacji
trzeba dopuścić plugin w `allow-plugins`. Plugin sprawdza wszystkie domyślne
nazwy konfiguracji obsługiwane przez narzędzia:

- PHPCS: `.phpcs.xml`, `phpcs.xml`, `.phpcs.xml.dist`, `phpcs.xml.dist`;
- PHPStan: `phpstan.neon`, `phpstan.neon.dist`, `phpstan.dist.neon`.

Jeśli znajdzie konfigurację danego narzędzia, zachowuje ją bez zmian i wypisuje
informację. Sprawdź wtedy, czy zawiera odwołanie do wspólnych reguł i pełny
zakres katalogów. Przykład PHPCS dla projektu z `src/` i `tests/`:

```xml
<?xml version="1.0"?>
<ruleset name="Project">
    <rule ref="vendor/besmartand-pro/php-quality-config/phpcs/phpcs.xml"/>
    <file>src</file>
    <file>tests</file>
</ruleset>
```

Przykład PHPStan:

```neon
includes:
    - vendor/besmartand-pro/php-quality-config/phpstan/base.neon

parameters:
    paths:
        - src
        - tests
```

Wspólna baza PHPStan nie definiuje już `paths`: zakres należy do konfiguracji
aplikacji. Jeśli wywołujesz bazę bezpośrednio przez `-c`, musisz przekazać ścieżki
w CLI. Zalecane wywołanie to `php vendor/bin/phpstan analyse` z konfiguracją root.

Od wersji 1.2.1 plugin tworzy konfiguracje bez końcówki `.dist`.
Istniejące konfiguracje, w tym pliki `.dist`, zachowuje bez zmian.
Od wersji 1.2.2 instalacja usuwa z głównego `.gitignore` dokładne wpisy
`phpcs.xml` i `phpstan.neon`, także z początkowym `/`. Zacommituj tę zmianę
razem z konfiguracjami, żeby te same pliki trafiały do CI i do IDE.
Dodając katalog testów po instalacji, dopisz go do obu konfiguracji.
Usunięcie paczki pozostawia konfiguracje projektu; usuń lub zmień wtedy ich
odwołania do paczki. `--no-plugins` wyłącza automatyczną konfigurację.
`--no-scripts` pozostawia obsługę zdarzeń przez pluginy.
Przy `install --no-dev` w świeżym checkoutcie paczka developerska nie jest
instalowana i nie tworzy konfiguracji.

## Niestandardowe katalogi

Przed pierwszą instalacją możesz ustawić w głównym `composer.json`:

```json
{
  "extra": {
    "php-quality-config": {
      "paths": ["src", "spec/php"]
    }
  }
}
```

Ścieżki muszą wskazywać istniejące katalogi względem roota projektu.
Plugin obsługuje również własny `config.vendor-dir`. Jeśli nie ma `src/` ani
`tests/` i nie podano własnych ścieżek, wypisuje instrukcję zamiast generować
konfigurację o nieznanym zakresie. Po ustawieniu ścieżek uruchom `composer install`.
`extra.php-quality-config.paths` służy wyłącznie do generowania brakujących
konfiguracji; późniejsze zmiany rób bezpośrednio w plikach root.

## GitLab CI

Job jakości powinien uruchamiać narzędzia z roota aplikacji, bez wymuszania
konfiguracji w `vendor` i bez nadpisywania zakresu katalogów:

```sh
php -d memory_limit=4G vendor/bin/phpcs --cache=.phpcs_cache -p
php -d memory_limit=4G vendor/bin/phpstan analyse
```

Przed przejściem na nowe `ci-templates` zacommituj konfiguracje root, również
w projektach mających już własne pliki. Przenieś `WEB_TESTS_DIR` do konfiguracji
obu narzędzi. CI i IDE korzystają wtedy z konfiguracji tego samego projektu.

## TwigCS

```sh
php vendor/bin/twigcs --config vendor/besmartand-pro/php-quality-config/twigcs/.twig_cs.dist.php templates/
```

## Testy paczki

W środowisku PHP 8.4+ z Composerem, w izolowanym katalogu tymczasowym:

```sh
php tests/install.php
```

Test instaluje prawdziwe zależności Composer (wymaga sieci lub cache), sprawdza
instalację i aktualizację pluginu oraz uruchamia PHPCS i PHPStan z wygenerowanych
konfiguracji. Nie używa aplikacji ani bazy projektu. Istniejące regresje reguł
można uruchomić z roota aplikacji mającej zainstalowane zależności:

```sh
sh /sciezka/do/php-quality-config/tests/phpcs.sh
sh /sciezka/do/php-quality-config/tests/twigcs.sh
```
