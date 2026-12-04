# Odstúpenie od zmluvy

Samostatný modul pre PrestaShop so slovenským zákazníckym formulárom a evidenciou podaní.

## Inštalácia

1. V správcovi modulov nahrajte ZIP balík s koreňovým priečinkom `odstupenieodzmluvy`.
2. V konfigurácii modulu nastavte orientačnú lehotu, e-mail na upozornenia a prípadné pokyny na vrátenie tovaru. Predvolená lehota je 14 dní.
3. Otvorte **Objednávky → Odstúpenia od zmluvy**. Prístup zamestnancov nastavíte oprávneniami PrestaShopu.
4. Overte viditeľnosť odkazu **Odstúpiť od zmluvy tu** v pätičke mobilnej aj desktopovej témy. Formulár má vlastnú URL, ktorú môžete pridať aj do menu či poučenia o odstúpení.
5. Otestujte odoslanie zákazníckeho potvrdenia aj upozornenia obchodníkovi. Modul používa poštu PrestaShopu a e-mail obchodu ako odosielateľa.

## Správanie pri podaní

- Prihlásený zákazník vidí objednávky svojho účtu v aktuálnom obchode. Položky načíta výber objednávky, prípadne tlačidlo **Načítať položky**.
- Farebné označenie vychádza z posledného zaznamenaného prechodu objednávky do stavu **Doručené**. Pri chýbajúcom zázname sa zobrazí **Doručenie neevidované**. Označenie je orientačné a dostupnosť podania neobmedzuje.
- Hosť môže položky opísať ručne aj pri neznámom ID objednávky. Na ich zobrazenie z objednávky použije číselné ID, e-mail použitý pri objednávke a overovací kód zaslaný na tento e-mail.
- Podanie sa uloží pred pokusom o odoslanie správ. Stav **Prijaté poštou** znamená, že odoslanie prijala poštová služba PrestaShopu. Doručenie do schránky závisí od poštovej služby.

## Opakovanie e-mailov po výpadku

V detaile podania je ručné opakovanie. Pre automatické spracovanie čakajúcich správ nastavte každých päť minút spustenie tohto súboru s PHP CLI pod používateľom webu:

```sh
php /cesta/k/prestashopu/modules/odstupenieodzmluvy/bin/retry.php
```

Potvrdenie pri novom podaní sa modul snaží odoslať okamžite. Každý príjemca sa opakuje samostatne, najviac päť automatických pokusov vrátane prvého pokusu. Používajte PHP verziu podporovanú vašou verziou PrestaShopu.

Po odinštalovaní sa evidencia a nastavenia uchovajú v databáze pre prípad opätovnej inštalácie. Pri plánovaní uchovávania osobných údajov zahrňte aj tabuľku s príponou `odzw_withdrawal`.
