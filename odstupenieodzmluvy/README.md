# Odstúpenie od zmluvy

Samostatný modul pre PrestaShop so slovenským zákazníckym formulárom a evidenciou podaní.

## Inštalácia

1. V správcovi modulov nahrajte ZIP balík s koreňovým priečinkom `odstupenieodzmluvy`.
2. V konfigurácii modulu nastavte orientačnú lehotu, e-maily na upozornenia a prípadné pokyny na vrátenie tovaru. Predvolená lehota je 14 dní. Viac e-mailových adries oddeľte čiarkami. Pri prázdnom poli modul použije kontaktný e-mail obchodu.
3. Otvorte **Objednávky → Odstúpenia od zmluvy**. Prístup zamestnancov nastavíte oprávneniami PrestaShopu.
4. Overte viditeľnosť odkazu **Odstúpiť od zmluvy tu** v pätičke mobilnej aj desktopovej témy. Formulár má vlastnú URL, ktorú môžete pridať aj do menu či poučenia o odstúpení.
5. Otestujte odoslanie zákazníckeho potvrdenia aj upozornenia obchodníkovi. Modul používa poštu PrestaShopu a e-mail obchodu ako odosielateľa.

## Správanie pri podaní

- Prihlásený zákazník vidí objednávky svojho účtu v aktuálnom obchode. Položky načíta výber objednávky, prípadne tlačidlo **Načítať produkty**.
- Farebné označenie vychádza z posledného zaznamenaného prechodu objednávky do stavu **Doručené**. Pri chýbajúcom zázname sa zobrazí **Doručenie neevidované**. Označenie je orientačné a dostupnosť podania neobmedzuje.
- Hosť môže položky opísať ručne aj pri neznámom ID objednávky. Na načítanie položiek zadá ID alebo referenciu a e-mail použitý pri objednávke. Potom použije metódu nastavenú obchodníkom.
- Podanie sa uloží pred pokusom o odoslanie správ. Stav **Prijaté poštou** znamená, že odoslanie prijala poštová služba PrestaShopu. Doručenie do schránky závisí od poštovej služby.

## Načítanie položiek pre hosťa

V nastaveniach modulu zvoľte jednu metódu.

- **Kód z e-mailu**. Hosť zadá kód zaslaný na adresu objednávky.
- **PSČ z objednávky**. Platí uložené PSČ z dodacej alebo fakturačnej adresy. Porovnanie ignoruje medzery a veľkosť písmen. Písmená, číslice, pomlčky a úvodné nuly zostávajú súčasťou porovnania.
- **Bez dodatočného overenia**. Modul skontroluje zhodu ID alebo referencie a e-mailu.

Pri novej inštalácii sa použije kód z e-mailu. Z aktualizácie v0.1.1 sa preberie povolená metóda. Ak bolo povolených viac možností, modul vyberie najsilnejšiu z nich v poradí kód z e-mailu, PSČ a zhodný e-mail bez ďalšieho overenia. Ak boli všetky vypnuté, predvolenou metódou bude kód z e-mailu.

## Prijatie podania od hosťa

- **Prijať aj podanie bez zhody s objednávkou** (predvolené). Hosť môže opísať položky ručne v rovnakej sekcii, kde sa načítavajú produkty. Ak nevie uviesť ID ani referenciu, môže do opisu pridať napríklad číslo faktúry alebo približný dátum nákupu. Pri nezhode zostane podanie bez automatického priradenia k objednávke.
- **Vyžadovať zhodu objednávky a e-mailu**. Podanie sa prijme, keď sa zadaný e-mail zhoduje s e-mailom objednávky identifikovanej ID alebo referenciou. Ručný opis položiek je po splnení tejto podmienky stále možný. Dodatočný kód alebo PSČ slúžia len na načítanie položiek.

Pri oboch pravidlách je potrebný platný e-mail na odoslanie potvrdenia. Položky sa zobrazia iba po úspešnom overení vybranou metódou a pri jednoznačnom určení objednávky. Ak spoločná referencia označuje viac objednávok, na načítanie položiek treba použiť číselné ID.

Aktualizácia zachová existujúce podania a nevyžaduje odinštalovanie modulu.

## Opakovanie e-mailov po výpadku

V detaile podania je ručné opakovanie. Pre automatické spracovanie čakajúcich správ nastavte každých päť minút spustenie tohto súboru s PHP CLI pod používateľom webu:

```sh
php /cesta/k/prestashopu/modules/odstupenieodzmluvy/bin/retry.php
```

Potvrdenie aj upozornenia pri novom podaní sa modul snaží odoslať okamžite. Automatické odoslanie sa môže pokúsiť najviac päťkrát vrátane prvého pokusu. Pri čiastočnom výpadku sa upozornenie opakuje iba pre adresy, pri ktorých pošta odoslanie ešte neprijala. Používajte PHP verziu podporovanú vašou verziou PrestaShopu.

Po odinštalovaní sa evidencia a nastavenia uchovajú v databáze pre prípad opätovnej inštalácie. Pri plánovaní uchovávania osobných údajov zahrňte aj tabuľku s príponou `odzw_withdrawal`.
