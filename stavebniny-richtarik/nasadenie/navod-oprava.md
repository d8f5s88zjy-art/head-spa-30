# Oprava 3 správy webu Stavebniny Richtárik

Návod pre toho, kto nahrá opravu na server programom FileZilla. Trvá to asi pol hodiny.

V súbore **{SUBOR}** je nová verzia správy webu. Je to {SUBOROV} súborov v priečinku sprava. Verzia správy je **{VERZIA}**.

**Tento balík nahrádza aj opravu 2.** Opravu 2 už samostatne nenahrávajte, ani keď ste ju ešte nenahrali. Stačí nahrať tento balík.

## Čo sa mení a čo nie

Na server nahráte len priečinok sprava. Stránky webu, fotky a PDF nenahrávate.

Údaje v správe, história zmien, meno a heslo do správy ostávajú tak, ako sú.

Pri prvom prihlásení správa sama pripraví staré stránky na úpravy. Potom Mário zmení aj ceny v starých novinkách, časté otázky, zľavy, dopravu pri akciách, adresu firmy a texty pre Google. Stránky webu pritom vyzerajú rovnako. Jediná viditeľná zmena: na stránke Akciový leták pribudnú staršie letáky zo stránky Akcie.

Kroky 1 a 11 až 15 sa robia v správe webu. Treba na ne meno a heslo Mária. Ak ich nepoznáte, urobte tieto kroky spolu s ním.

## Pred nahratím

1. Mário otvorí v prehliadači www.stavebninyrichtarik.sk/sprava a prihlási sa. Hore má byť **Všetko je na webe ✓**. Ak je tam **Nezverejnené**, klikne naň a potom na **Zahodiť zmenu**. Po oprave tú zmenu urobí znova. Potom klikne **Odhlásiť**.

!> Kým nedokončíte krok 15, správu nepoužívajte a nič v nej nezverejňujte.

2. Stiahnite súbor {SUBOR} a rozbaľte ho. Na Windows naň kliknite pravým tlačidlom a vyberte **Extrahovať všetko**. Na Macu naň dvakrát kliknite. Vznikne priečinok **sprava**. Na Windows je vo vnútri priečinka s menom súboru.

V rozbalenom priečinku sprava chýba priečinok semeno a súbor verzia.json. Tak je to správne. Nič do neho nepridávajte.

## Nahratie

3. Otvorte FileZillu a pripojte sa na server tak ako pri nahrávaní webu.

4. V menu hore kliknite **Prenos**, potom **Typ prenosu** a potom **Binárny**. V anglickej FileZille je to Transfer, Transfer type a Binary. Inak by server súbory pri nahrávaní zmenil.

5. Vpravo je server. Otvorte tam priečinok, v ktorom je súbor **index.html** a priečinok **sprava**. Do priečinka sprava nevchádzajte.

6. Vľavo je váš počítač. Otvorte rozbalený priečinok tak, aby ste vľavo videli priečinok **sprava**.

7. Priečinok sprava chyťte myšou a pretiahnite ho doprava na voľné miesto v zozname servera. Nepúšťajte ho na priečinok sprava ani na iný priečinok.

8. FileZilla sa spýta, čo so súbormi, ktoré už na serveri sú. Vyberte **Prepísať**. Zaškrtnite **Vždy vykonať túto činnosť** a pod ním aj políčko, že to platí len pre aktuálny front. Kliknite **OK**. V anglickej FileZille je to Overwrite, Always use this action a Apply to current queue only.

9. Počkajte, kým je dole záložka **Súbory vo fronte** prázdna. Potom kliknite na záložku **Zlyhané prenosy**. Musí byť prázdna. V anglickej FileZille sú to Queued files a Failed transfers.

ak> V záložke Zlyhané prenosy niečo je. Pretiahnite priečinok sprava ešte raz celý podľa krokov 7 až 9.

10. V prehliadači otvorte www.stavebninyrichtarik.sk/sprava. Kým sa nové súbory načítajú, je tam nadpis **Správa sa aktualizuje**. Počkajte minútu a stránku načítajte znova. Čakajte, kým tento nadpis zmizne a ukáže sa **Prihlásenie**. Potom počkajte ešte jednu minútu.

ak> Správa sa aktualizuje je tam aj po 5 minútach. Nahrajte priečinok sprava znova podľa krokov 7 až 9.

## Prvé prihlásenie a kontrola

11. Mário sa prihlási svojím menom a heslom ako doteraz. Prvé otvorenie môže trvať aj pol minúty, lebo správa pripravuje staré stránky. Nič nestláčajte a počkajte.

ok> Na Domove je zelený oznam, ktorý začína vetou Správa je aktualizovaná. Hore je Všetko je na webe ✓.

12. Na Domove kliknite **Nastavenia** a potom **Skontrolovať server**. Každý riadok má vľavo farebný pruh. Zelený pruh je v poriadku.

ok> Pri riadku Príprava starých stránok na úpravy je zelený pruh a veta Hotovo, napríklad Hotovo: 83 z 83 stránok. Obe čísla sú rovnaké. Pri riadku Web zodpovedá uloženým údajom je V poriadku. Úplne dole je Verzia správy: {VERZIA}.

!> Červený pruh nesmie byť pri žiadnom riadku. Žltý pruh pri riadku o súbore .htaccess je na tomto serveri v poriadku. Celú stránku kontroly odfoťte a fotku pošlite tomu, kto vám poslal túto opravu.

13. Skúška: Mário zmení cenu v novinke Dekoračné kamene. Na Domove klikne **Novinky** a potom **Dekoračné kamene**. Pod nadpisom **Ceny na tejto stránke** klikne pri cenníku **Upraviť**. Prepíše jednu cenu na správnu cenu a klikne **Uložiť**.

14. Na obrazovke novinky klikne dole **Pozrieť náhľad**.

ok> V náhľade pri Čo sa zmení je stará a nová cena. Nikde nie je červená chyba.

Ak je v náhľade tlačidlo **Nahradiť starú cenu aj tam**, Mário naň klikne. Stará cena sa tak zmení aj v texte pre Google a v odpovedi na otázku o cene.

15. Mário klikne **Zverejniť na webe**.

ok> Správa napíše Hotovo. Zmena je na webe. Na stránke Dekoračné kamene je nová cena.

Ak to bola len skúška a cena má byť stará, Mário ju vráti. Na Domove klikne **História a Vrátiť späť**, pri prvom zázname hore **Vrátiť** a potom **Zverejniť na webe**.

Ako meniť ďalšie veci, je v návode pre majiteľa navod-sprava.pdf a v správe pod **Pomoc**.

## Keď niečo nejde

Ak je pri kontrole servera červený pruh, nič nezverejňujte. Odfoťte celú stránku kontroly a pošlite ju tomu, kto vám poslal túto opravu.

Ak je pri riadku Príprava starých stránok na úpravy žltý pruh, web je v poriadku. Len niektorú starú stránku zatiaľ nejde meniť. Stránku kontroly odfoťte a pošlite. Správu potom môžete normálne používať.

Ak sa namiesto správy ukáže Správa sa aktualizuje, Niečo sa nepodarilo, biela stránka alebo anglická chyba s číslom 500, počkajte minútu a stránku načítajte znova. Ak to ostane, nahrajte celý priečinok sprava znova podľa krokov 4 až 10. Web ani údaje v správe to nepokazí.

Ak chyba ostane, odfoťte obrazovku správy a okno FileZilly. Heslá na fotke nesmú byť. Fotky pošlite tomu, kto vám poslal túto opravu.

Na serveri nič nemažte. Jedinú výnimku opisuje časť Návrat k starej správe. Nahrajte len priečinok sprava z tohto súboru, nič iné.

Balík celého webu v piatich častiach na tento server nenahrávajte. Je len na prvé nahratie webu na nový hosting.

## Návrat k starej správe

Toto robte, len keď vám to povie ten, kto vám poslal túto opravu. Dodržte poradie. Najprv sa vráti príprava v správe, až potom sa nahrá starý balík.

1. Mário klikne na Domove **História a Vrátiť späť**. Pri zázname **Príprava starých stránok na úpravy** klikne **Vrátiť** a potvrdí to.

ok> Správa napíše Príprava starých stránok je vrátená.

ak> Správa napíše, že prípravu už nejde vrátiť samostatne. Vtedy starý balík nenahrávajte. Odfoťte obrazovku a pošlite ju.

2. Až potom nahrajte priečinok sprava zo súboru **richtarik-sprava-oprava-2.zip** podľa krokov 2 až 9.

3. Vo FileZille vpravo otvorte priečinok sprava a v ňom priečinok obrazovky. Zmažte v ňom súbory **bloky.php** a **caste.php**. Patria len k tejto oprave. Bez ich zmazania ostane v správe nadpis Správa sa aktualizuje.

ok> Správa sa otvorí. Pri kontrole servera je dole Verzia správy: e70c6d21.

Kontrolný súčet SHA256 súboru {SUBOR}:

{SHA256}
