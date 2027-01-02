# Handleiding van DocumentToArticle (DTA)

[English version](../manual.md) · [Veelgestelde vragen](veelgestelde-vragen.md)

- [Installeren en bijwerken](#installeren-en-bijwerken)
- [Het dashboard](#het-dashboard)
- [Een artikel maken](#een-artikel-maken)
- [Meer documenten tegelijk](#meer-documenten-tegelijk)
- [Een document toevoegen aan een bestaand artikel](#een-document-toevoegen-aan-een-bestaand-artikel)
- [Een artikel bijwerken met een nieuwe versie van het document](#een-artikel-bijwerken-met-een-nieuwe-versie-van-het-document)
- [Afbeeldingen nakijken](#afbeeldingen-nakijken)
- [Wat komt mee, per bestandssoort](#wat-komt-mee-per-bestandssoort)
- [Gescande pdf's](#gescande-pdfs)
- [Opties en rechten](#opties-en-rechten)
- [Veiligheid en privacy](#veiligheid-en-privacy)
- [Verwijderen](#verwijderen)

## Installeren en bijwerken

1. Download `pkg_documenttoarticle-x.y.z.zip` bij [Releases](https://github.com/koelmanlabs/documenttoarticle/releases).
2. Ga naar Systeem > Installeren > Extensies en upload het bestand.

Nieuwe versies verschijnen bij Systeem > Bijwerken > Extensies. Versies van vóór 1.3.0 zoeken niet naar updates; installeer de nieuwste versie daar één keer zelf overheen.

## Het dashboard

Componenten > DocumentToArticle opent het dashboard. Vandaar maak je een nieuw artikel, voeg je een document toe aan een bestaand artikel of werk je een artikel bij. Je ziet er ook de laatste artikelen die uit een document zijn gemaakt, en de artikelen waarin nog afbeeldingen ontbreken. Artikelen van vóór versie 1.4.0 staan niet in de eerste lijst.

Beheerders zien ook of de site er klaar voor is: welke bestandssoorten aan staan, hoe groot een document mag zijn en of afbeeldingen kunnen worden opgeslagen.

## Een artikel maken

1. Ga naar Componenten > DocumentToArticle en klik op **Nieuw artikel maken**.
2. Kies een document en een categorie.
3. Laat de titel leeg om de titel uit het document te gebruiken. Heeft het document geen titel, dan wordt het de naam van het bestand.
4. Klik op **Document omzetten**.

Het artikel opent in het gewone bewerkscherm. Het is nog niet gepubliceerd, dus je kunt het eerst nakijken.

## Meer documenten tegelijk

Kies op hetzelfde formulier meer dan één bestand. Houd Ctrl (of Cmd op een Mac) ingedrukt terwijl je de bestanden aanklikt, of sleep ze naar het veld. Elk document wordt een eigen artikel in de gekozen categorie, met de titel uit het document.

De documenten worden één voor één omgezet. In de lijst staat per document een link naar het artikel, of waarom het niet lukte. Gaat er één mis, dan gaan de andere gewoon door. Laat de pagina open tot alles klaar is. Met **Stoppen na dit document** kun je eerder ophouden; artikelen die al gemaakt zijn, blijven staan.

## Een document toevoegen aan een bestaand artikel

**Bovenaan of onderaan het artikel**

1. Ga naar Componenten > DocumentToArticle en klik op **Toevoegen aan bestaand artikel**.
2. Kies het document en het artikel, en of het bovenaan of onderaan moet komen.
3. Klik op **Document omzetten**. Het artikel opent met het document erin.
4. Kijk het na en sla het op. Kies je Sluiten, dan blijft het artikel zoals het was.

**Midden in de tekst**

1. Open het artikel in het beheer.
2. Zet de cursor op de plek waar het document moet komen.
3. Klik in de editor op **Document invoegen**. Bij TinyMCE staat dat onder **CMS inhoud**.
4. Kies het document en klik op **Invoegen**.
5. Sla het artikel op.

Wat er al stond, blijft staan. De titel van het document wordt een kop.

De afbeeldingen staan meteen op de site, ook als je het artikel daarna niet opslaat. Ruim ze dan op bij Media. Beide manieren werken alleen in het beheer, niet bij bewerken op de site zelf.

## Een artikel bijwerken met een nieuwe versie van het document

Is het document aangepast? Dan hoef je geen nieuw artikel te maken.

1. Ga naar Componenten > DocumentToArticle en klik op **Bestaand artikel bijwerken**. Bij een artikel in de lijst op het dashboard kun je ook op **Bijwerken met nieuwe versie** klikken.
2. Kies het nieuwe document en het artikel.
3. Klik op **Document omzetten**. Het artikel opent met de nieuwe tekst in plaats van de oude.
4. Kijk het na en sla het op. Kies je Sluiten, dan blijft de oude tekst staan.

- De titel, categorie, tags en andere instellingen van het artikel blijven. Het adres ook.
- **Wat je zelf in de oude tekst hebt aangepast, staat niet in de nieuwe.** Pas het aan in het document, of doe het opnieuw. Staan versies aan bij de opties van Artikelen, dan vind je de oude tekst na het opslaan nog terug bij **Versies**.
- Afbeeldingen die niet zijn veranderd, worden niet nog eens opgeslagen. Afbeeldingen die je met versie 1.6.0 of nieuwer hebt toegevoegd bij Afbeeldingen nakijken, komen op dezelfde plek terug. Kijk ze na, want in een Word-document kunnen de plekken van grafieken verschuiven.
- Afbeeldingen die niet meer worden gebruikt, blijven in de map staan. Haal ze weg bij Media als je dat wilt.
- Een "Lees meer" komt na hetzelfde aantal alinea's als eerst.

## Afbeeldingen nakijken

Is er iets met de afbeeldingen, dan zie je eerst dit scherm. Het toont afbeeldingen die ontbreken, waarvan het bestand weg is, of die van een andere website komen.

- Kies alle ontbrekende bestanden tegelijk. Ze vinden hun plek op naam.
- Of kies een bestand voor één afbeelding.
- Of sla het over. Op het dashboard staan de artikelen waarin nog iets ontbreekt.

Heb je een afbeelding niet nodig, haal dan in het artikel de tekst tussen blokhaken weg.

## Wat komt mee, per bestandssoort

Het artikel volgt de stijl van je site. Lettertypes, kleuren en kolommen blijven met opzet weg.

### Word, LibreOffice en OpenOffice (.docx, .docm, .odt)

Koppen, vet en cursief, lijsten, tabellen, links, citaten, voetnoten en afbeeldingen komen mee.

- **Koppen** komen uit de stijlen in het document (Kop 1, Titel). Zonder zulke stijlen worden regels met grotere letters ook herkend. Dat is een inschatting, dus kijk ze na.
- **Formules** worden tekst op één regel, zoals x=(-b±√(b²-4ac))/2a.
- **De inhoudsopgave** blijft weg, omdat paginanummers op een website niets zeggen.
- **Grafieken, SmartArt en tekeningen** die een browser niet kan tonen blijven weg. Hun plek is gemarkeerd, zodat je er een schermafbeelding kunt uploaden.
- **Bijgesneden foto's** blijven bijgesneden als het JPG of PNG is. Andere soorten, heel grote foto's en sommige gedraaide foto's komen in hun geheel mee, dus ook het weggesneden deel.
- **Oude .doc-bestanden** werken niet. Sla ze eerst op als .docx of .odt.

### Pdf

Een pdf legt alleen vast welke letters waar op de bladzijde staan. Koppen, alinea's, lijsten, tabellen, kolommen en voetnoten worden daaruit afgeleid. Dat gaat meestal goed, maar is minder zeker dan bij Word. Heb je het oorspronkelijke document nog, gebruik dan dat.

- Paginanummers, kop- en voetteksten en de inhoudsopgave blijven weg.
- Grafieken en tekeningen komen als afbeelding mee.
- Een pdf met een wachtwoord of met meer dan 1000 bladzijden wordt geweigerd.

### Rekenbladen (.xlsx, .xlsm, .ods, .csv)

Elk zichtbaar blad wordt een tabel. Zijn er meer bladen, dan staat de naam erboven.

- Van een formule komt de laatste uitkomst mee, zoals de cel die toont.
- Verborgen bladen, rijen en kolommen blijven weg, en lege ook.
- Grafieken, afbeeldingen, kleuren en randen komen niet mee.
- Een tabel van meer dan 30.000 cellen wordt geweigerd. Sla oude .xls-bestanden eerst op als .xlsx.

### Tekst (.txt)

Een lege regel begint een nieuwe alinea. Regels met een streepje, punt of nummer worden een lijst, korte regels in hoofdletters worden koppen en regels met tabs worden een tabel. Webadressen worden links.

### Markdown (.md)

Een Markdown-bestand bevat zelf meestal geen afbeeldingen, het verwijst ernaar.

- Een afbeelding met een webadres blijft gelinkt. Je krijgt te zien van welke websites ze komen, want zo'n site kan zien wie je pagina bekijkt en kan de afbeelding weghalen.
- Een afbeelding op de computer van de schrijver kan niet meekomen. Die voeg je toe in het scherm Afbeeldingen nakijken.

### Webpagina's (.html)

Deze staan **standaard uit**, omdat ze de meeste voorzichtigheid vragen. Een beheerder kan ze toestaan bij Opties > Bestandssoorten. Scripts, menu's, formulieren, ingesloten video's en verborgen tekst blijven altijd weg. Afbeeldingen staan meestal in een map naast de pagina; voeg die toe in het scherm Afbeeldingen nakijken.

## Gescande pdf's

Een scan is een foto van een bladzijde en bevat geen tekst. Installeer om die te lezen `plg_documenttoarticle_ocr-x.y.z.zip`, na DocumentToArticle. Dat bestand is ongeveer 7,5 MB en staat na het installeren meteen aan. Kies daarna een gescande pdf net als elke andere.

- Je eigen browser leest de scan. Dat duurt een paar seconden per bladzijde.
- **Lees het resultaat altijd na.** Letters en cijfers kunnen verkeerd zijn. Een melding noemt de herkende bladzijden.
- Nederlands en Engels zitten erin. Handschrift werkt niet.
- Vet, cursief en links gaan verloren. Tabellen met lijnen komen mee; zonder lijnen lukt het vanaf drie rijen.

Is het bestand te groot voor je server, verhoog dan `upload_max_filesize` en `post_max_size` in PHP.

## Opties en rechten

Ga naar Componenten > DocumentToArticle > Opties.

| Optie | Standaard | Wat het doet |
|---|---|---|
| Bestandssoorten | Alles aan, behalve webpagina's (.html) | Welke bestanden mensen mogen omzetten. Andere bestanden worden geweigerd. |
| Categorie die al is ingevuld | Geen | Staat ingevuld op het formulier. Je kunt nog een andere kiezen. |
| Toegang | Standaard van de site | Wie nieuwe artikelen mag zien als ze gepubliceerd zijn |
| "Lees meer" na dit aantal alinea's | 0 | Zet een "Lees meer" in nieuwe artikelen. Met 0 komt die er niet. |
| Uiterlijk van tabellen | Gewoon | Strepen, lijnen of allebei. Werkt met een template dat Bootstrap gebruikt, zoals Cassiopeia. |
| Brede tabellen laten schuiven op kleine schermen | Nee | Een brede tabel kun je dan op een telefoon opzij schuiven. Ook hiervoor is Bootstrap nodig. |
| Map voor afbeeldingen | `documents` | Map binnen `images`. Elk document krijgt daarin een eigen map. |
| Grootste breedte in pixels | 1600 | Bredere foto's worden verkleind. Met 0 blijft elke foto zoals die is. |

Nieuwe artikelen zijn altijd nog niet gepubliceerd. Daar is geen optie voor.

Super Users en Administrators kunnen de extensie meteen gebruiken. Wil je dat een andere groep dat ook kan, geef die groep dan het recht **Beheertoegang** bij Opties > Rechten. Gebruikers moeten ook artikelen mogen maken in de categorie die ze kiezen.

## Veiligheid en privacy

- Het document zelf wordt niet op je site bewaard. Voor het dashboard worden alleen de soort document, de datum en het artikel onthouden.
- Geen enkel document gaat naar een dienst van buiten. Een pdf gaat zelfs niet naar je eigen server: je browser leest die en stuurt alleen de tekst en afbeeldingen.
- Macro's worden nooit uitgevoerd of overgenomen. Je krijgt een melding als ze zijn weggelaten.
- Beschadigde bestanden en bestanden die een site willen aanvallen worden geweigerd.
- Verborgen gegevens, zoals de plek waar een foto is gemaakt, gaan uit JPG en PNG. Uit GIF en WebP niet.
- Tekst tussen accolades, zoals `{loadposition x}`, kan door Joomla-plugins worden uitgevoerd. Je krijgt een waarschuwing als die in een document staat.

Dit is geen virusscanner.

## Verwijderen

Ga naar Systeem > Beheren > Extensies, zoek op DocumentToArticle en verwijder het pakket. Gebruik je de tekstherkenning, verwijder die dan eerst. Je artikelen en de afbeeldingen daarin blijven staan.
