# Oprava správy webu Stavebniny Richtárik

Návod pre toho, kto nahrá opravu na server programom FileZilla. Trvá to asi pol hodiny.

V súbore **{SUBOR}** je nová verzia správy webu. Je to {SUBOROV} súborov v priečinku sprava. Verzia správy je **{VERZIA}**.

## Čo sa mení a čo nie

Mení sa len priečinok sprava na serveri.

Stránky webu, fotky a PDF sa nemenia. Údaje v správe, história zmien, meno a heslo do správy ostávajú tak, ako sú.

Kroky 1 a 11 až 15 sa robia v správe webu. Treba na ne meno a heslo do správy. Ak ich nepoznáte, urobte tieto kroky spolu s majiteľom.

## Pred nahratím

1. V prehliadači otvorte www.stavebninyrichtarik.sk/sprava a prihláste sa. Hore má byť **Všetko je na webe ✓**. Ak je tam **Nezverejnené**, kliknite naň a potom na **Zahodiť zmenu**. Po oprave tú zmenu urobte znova. Potom kliknite **Odhlásiť**.

!> Kým nedokončíte krok 15, správu nepoužívajte a nič v nej nezverejňujte.

2. Rozbaľte súbor {SUBOR}. Na Windows naň kliknite pravým tlačidlom a vyberte **Extrahovať všetko**. Na Macu naň dvakrát kliknite. Vznikne priečinok **sprava**. Na Windows je vo vnútri priečinka s menom súboru.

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

10. Potom počkajte 5 minút. Server si nové súbory načíta až po chvíli.

## Kontrola

11. V prehliadači otvorte www.stavebninyrichtarik.sk/sprava a prihláste sa menom a heslom ako doteraz.

ok> Hore je Všetko je na webe ✓ a na Domove nie je žltá veta Web bol nahratý zo staršej verzie.

12. Kliknite **Nastavenia** a potom **Skontrolovať server**. Každý riadok má vľavo farebný pruh. Zelený pruh je v poriadku.

ok> Pri riadku Zápis do súborov webu je Správa vie bezpečne prepisovať stránky. Pri riadku Web zodpovedá uloženým údajom je V poriadku. Úplne dole je Verzia správy: {VERZIA}.

!> Červený pruh nesmie byť pri žiadnom riadku. Žltý pruh pri riadku o súbore .htaccess je na tomto serveri v poriadku. Celú stránku kontroly odfoťte a fotku pošlite tomu, kto vám poslal túto opravu.

13. Malá skúška: kliknite dvakrát hore vľavo na **Späť**. Na Domove kliknite **Texty stránok**. Pod nadpisom Služby je pole s jednou vetou. Na koniec vety pripíšte slovo Skúška. Kliknite **Pozrieť náhľad**.

ok> V náhľade je Zmení sa 1 stránka.

ak> V náhľade je viac stránok, napríklad Zmení sa 72 stránok. Vtedy beží ešte stará správa. Nič nezverejňujte. Kliknite Zahodiť zmenu a potvrďte. Potom nahrajte priečinok sprava znova podľa krokov 4 až 10.

14. Kliknite **Zverejniť na webe**. Slovo Skúška je teraz na stránke Služby.

15. Skúšku hneď vráťte. Na Domove kliknite **História a Vrátiť späť**. Pri prvom zázname hore kliknite **Vrátiť**. Ukáže sa náhľad. Kliknite **Zverejniť na webe**.

ok> Hore je znova Všetko je na webe ✓. Stránka Služby je zase taká ako pred skúškou.

## Keď niečo nejde

Ak sa namiesto správy ukáže Správa sa aktualizuje, biela stránka alebo anglická chyba s číslom 500, nahrajte celý priečinok sprava znova podľa krokov 4 až 10. Web ani údaje v správe to nepokazí.

Ak chyba ostane, odfoťte obrazovku správy a okno FileZilly. Heslá na fotke nesmú byť. Fotky pošlite tomu, kto vám poslal túto opravu.

Na serveri nič nemažte. Nahrajte len priečinok sprava z tohto súboru, nič iné.

Balík celého webu v piatich častiach na tento server nenahrávajte. Je len na prvé nahratie webu na nový hosting.

Kontrolný súčet SHA256 súboru {SUBOR}:

{SHA256}
