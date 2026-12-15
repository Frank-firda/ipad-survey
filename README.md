# iPad Satisfaction Survey

Een interactieve feedbackkiosk waarmee bezoekers tijdens evenementen, workshops en open dagen eenvoudig hun ervaringen kunnen delen via een iPad.

## 📋 Over het project

De iPad Satisfaction Survey is een webapplicatie die is ontwikkeld om het verzamelen van feedback tijdens evenementen en workshops eenvoudiger en toegankelijker te maken.

Normaal gesproken ontvangen bezoekers na afloop van een evenement een enquête via e-mail. Omdat bezoekers deze enquête op een later moment moeten invullen, is de respons vaak relatief laag.

Dit project biedt hiervoor een oplossing door een iPad om te vormen tot een interactieve feedbackkiosk. Bezoekers kunnen hierdoor direct na een workshop of evenement hun mening geven.

Het systeem bestaat uit twee onderdelen:
- **Bezoekersomgeving:** Een eenvoudige enquête-interface die op een iPad wordt weergegeven.
- **Beheerdersomgeving:** Een omgeving waarin beheerders iPad-koppelingen kunnen beheren en verzamelde antwoorden kunnen bekijken en exporteren.

## ✨ Functionaliteiten

### Bezoekersomgeving (iPad)
- Een iPad koppelen aan een enquête door middel van een unieke koppelcode.
- Automatisch de juiste enquête of workshop weergeven.
- Eenvoudig een antwoord selecteren via het touchscreen.
- Visuele feedback wanneer een antwoord succesvol is verzonden.
- Automatisch terugkeren naar de beginpagina na het versturen van een antwoord.
- Voorkomen dat bezoekers toegang krijgen tot de beheerdersomgeving.

### Beheerdersomgeving
- Inloggen met een gebruikersnaam en wachtwoord.
- Een overzicht bekijken van actieve iPad-instanties.
- Nieuwe iPad-instanties aanmaken.
- Workshops aan iPad-instanties koppelen.
- Bestaande instanties beheren.
- Verzamelde antwoorden bekijken.
- Antwoorden exporteren naar een Excel-bestand.
- Resultaten filteren op datum en tijd.

## ⚙️ Werking

Het systeem werkt volgens het volgende proces:

1. Een beheerder logt in op de beheerdersomgeving.
2. De beheerder maakt een nieuwe iPad-instantie aan.
3. De benodigde gegevens en workshop worden ingesteld.
4. Het systeem genereert een unieke koppelcode.
5. De iPad wordt met deze code aan de juiste instantie gekoppeld.
6. Bezoekers kunnen via de iPad hun feedback achterlaten.
7. De antwoorden worden naar de back-end verstuurd en opgeslagen in de database.
8. De beheerder kan de verzamelde resultaten bekijken en exporteren naar Excel.

## 🏗️ Systeemarchitectuur

De applicatie is opgezet als een zelfstandige webapplicatie.

De belangrijkste onderdelen zijn:

| Onderdeel | Functie |
|---|---|
| Front-end | De bezoekers- en beheerdersinterface |
| Back-end | Verwerkt verzoeken en antwoorden |
| Database | Slaat instanties en enquêteantwoorden op |
| iPad | Functioneert als feedbackkiosk |
| Hosting | Maakt de applicatie online beschikbaar |

De iPad en beheerdersomgeving maken gebruik van dezelfde webapplicatie.

## 🔒 Beveiliging

Bij de ontwikkeling wordt rekening gehouden met de beveiliging van de applicatie.

Belangrijke aandachtspunten:
- De beheerdersomgeving is beveiligd met een gebruikersnaam en wachtwoord.
- Bezoekers mogen geen toegang krijgen tot de beheerdersomgeving.
- Koppelcodes worden gecontroleerd voordat een iPad wordt gekoppeld.
- Wachtwoorden mogen niet als leesbare tekst in de database worden opgeslagen.
- Invoer wordt gecontroleerd om ongeldige gegevens te voorkomen.
- De iPad kan met de functie *Begeleide toegang (Guided Access)* worden ingericht als kiosk.

## 📱 Gebruik

De applicatie is bedoeld voor gebruik op iPads tijdens onder andere:

- Open dagen.
- Workshops.
- Informatiedagen.
- Interne evenementen.
- Andere bijeenkomsten waarbij bezoekersfeedback gewenst is.

Een stabiele internetverbinding is noodzakelijk om antwoorden naar de back-end te versturen en op te slaan.

## 🛠️ Lokale installatie

De Laravel-app staat in de map `iPad-Survey` en gebruikt SQLite. Het bestand `database/database.sqlite` staat niet in Git; maak het aan vóór je migreert.

```bash
cd iPad-Survey
composer setup
```

Of handmatig (Windows PowerShell):

```powershell
cd iPad-Survey
copy .env.example .env
php artisan key:generate
New-Item -ItemType File -Path database\database.sqlite -Force
php artisan migrate
npm install
npm run build
php artisan serve
```

### Veelvoorkomende fouten

- **`database.sqlite does not exist`** — maak het lege bestand aan met `New-Item` (of `touch database/database.sqlite` op macOS/Linux) en run daarna opnieuw `php artisan migrate`.
- **`No application encryption key has been specified` / MissingAppKey** — kopieer eerst `.env.example` naar `.env` en vul de sleutel:

```powershell
copy .env.example .env
php artisan key:generate
```

Controleer daarna in `.env` dat `APP_KEY=` begint met `base64:`.

## 🛠️ Ontwikkeling

Dit project wordt ontwikkeld als onderdeel van de opleiding Software Developer aan Firda Sneek.

De ontwikkeling is verdeeld in de volgende fases:

1. Requirements – Het verzamelen en vastleggen van eisen.
2. Design – Het ontwerpen van de applicatie en database.
3. Coding – Het ontwikkelen van de applicatie.
4. Testing – Het testen van de functionaliteiten.
5. Deployment – Het publiceren en configureren van de applicatie.

## 📚 Documentatie

Bij dit project hoort aanvullende documentatie:

- Projectplan
- Functioneel ontwerp
- Technisch ontwerp
- Testplan
- Testcases
- Testrapport
- Acceptatietestcases
- Acceptatietestrapport
- Reflectieverslag

## 🚧 Projectstatus

De applicatie wordt ontwikkeld. De definitieve functionaliteiten en technische implementatie worden tijdens het ontwikkelproces verder uitgewerkt.

---

**Project:** iPad Satisfaction Survey  
**Ontwikkelaar:** Frank Aukema  
**Opdrachtgever:** Firda  
**Opleiding:** Software Developer – Firda Sneek
