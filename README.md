# hgabka/email-bundle

Email kezelő bundle Symfonyhoz és Sonata Adminhoz. Két fő funkciója van:

1. **Email sablonok (template type)** – tranzakciós levelek (kapcsolatfelvétel, jelszó-emlékeztető, aktiváció, …), amelyek váza PHP osztály, a tárgya/tartalma/címzettjei viszont nyelvenként szerkeszthetők az adminban.
2. **Üzenetek (hírlevelek) és feliratkozók** – listákra szervezett feliratkozók, kampányszerű kiküldés sorban (queue), leiratkozó linkekkel.

Mellette: közös layout, queue + cron alapú kiküldés, naplózás, fejlesztői átirányítás (redirect), bounce-ellenőrzés.

## Telepítés

```bash
composer require hgabka/email-bundle
```

```php
// config/bundles.php
Hgabka\EmailBundle\HgabkaEmailBundle::class => ['all' => true],
```

```yaml
# config/routes.yaml
hgabka_email:
    resource: '@HgabkaEmailBundle/Resources/config/routing.yaml'   # /messages/… (webverzió, leiratkozás)
```

Függőségek: `hgabka/utils-bundle`, `hgabka/media-bundle` (csatolmányok, képek), `a2lix/translation-form-bundle`, `twig/cssinliner-extra`, Symfony Mailer. A táblák `hg_email_*` előtaggal jönnek létre (migrációval): `email_template`, `email_layout`, `message`, `message_list`, `message_subscriber`, `message_queue`, `email_queue`, `email_log`, `email_campaign`, `attachment`, stb.

### Repók

A hgabka csomagok nem szerepelnek a Packagiten, ezért a projekt `composer.json`-jában fel kell venni a repóikat (a függőségek saját `repositories` mezőjét a Composer nem olvassa). A repók nyilvánosak, az `https` url-ekhez nem kell SSH kulcs. Aki GitHub SSH kulccsal dolgozik, használhatja a `git@github.com:hgabka/<név>.git` url-eket is. Kulcs nélkül az anonim GitHub API kérés-limit (60/óra) miatt a Composer előbb-utóbb tokent kérhet.

```json
"repositories": [
    {"type": "vcs", "url": "https://github.com/hgabka/utils-bundle.git"},
    {"type": "vcs", "url": "https://github.com/hgabka/doctrine-translatable.git"},
    {"type": "vcs", "url": "https://github.com/hgabka/doctrine-translatable-bundle.git"},
    {"type": "vcs", "url": "https://github.com/hgabka/acl-bundle.git"},
    {"type": "vcs", "url": "https://github.com/hgabka/security-acl.git"},
    {"type": "vcs", "url": "https://github.com/hgabka/media-bundle.git"},
    {"type": "vcs", "url": "https://github.com/hgabka/email-bundle.git"}
]
```

## Konfiguráció (`hgabka_email`)

```yaml
hgabka_email:
    default_sender:    { email: info@example.com, name: Acme }
    default_recipient: { email: office@example.com, name: Office }
    default_name: email_default_name
    editor_role: ROLE_EMAIL_ADMIN        # az admin szerkesztéséhez szükséges szerep

    # funkciók ki/bekapcsolása
    email_templates_enabled: true
    messages_enabled: true
    subscribers_enabled: true
    subscription_enabled: true
    editable_lists: false                # a feliratkozó választhat listát
    editable_layouts: false
    subscriptions: { use_names: true }

    # sablonok
    force_queueing: false                # minden sablonlevél a queue-n át menjen
    template_var_chars: { prefix: '%%', postfix: '%%' }    # vagy egy string: ugyanaz előtag/utótag
    template_var_reader_type: attribute  # attribute | annotation
    auto_create_text_parts: true
    excluded_recipient_classes: { message: [], email_template: [] }
    layout_file: '%kernel.project_dir%/var/layout/%locale%/email_layout.html'

    # üzenetek
    message_with_cc: false
    message_with_bcc: false
    message_return_path: ~
    email_return_path: ~
    return_path: bounce@example.com
    auto_append_unsubscribe_link: false
    message_extra_parameters: {}
    pre_defined_message_recipients: ~
    add_headers:                         # extra fejlécek
        X-Mailer: { type: text, value: hgabka }
    add_recipients: { cc: [], bcc: [] }

    # kiküldés
    send_limit: 50                       # egy cron futásban kiküldött levelek száma
    max_retries: 20
    delete_sent_messages_after: 2        # nap

    # naplózás
    message_logging: true
    log_path: '%kernel.logs_dir%/message'
    use_email_logging: true

    # fejlesztői átirányítás: a levelek ide menjenek a valódi címzettek helyett
    redirect:
        enable: true
        recipients: [dev@example.com]
        hosts: [localhost]               # csak ezeken a hosztokon aktív
        subject_append: true

    bounce_checking:
        after_process: delete            # delete | leave_as_is | mark_as_read
        account: { host: ~, port: ~, type: ~, address: ~, user: ~, pass: ~ }
```

## Sablonlevelek

### Template type

```php
use Hgabka\EmailBundle\Annotation\TemplateVar;
use Hgabka\EmailBundle\Model\AbstractEmailTemplateType;

class ContactEmailTemplateType extends AbstractEmailTemplateType
{
    protected array $formData = [];

    public function setFormData(array $formData): self { $this->formData = $formData; return $this; }

    #[TemplateVar(label: 'Név', placeholder: 'nev')]
    public function getName(): string { return $this->formData['name'] ?? ''; }
}
```

Az `EmailTemplateTypeInterface`-t megvalósító osztályok automatikusan a `hg_email.email_template_type` taget kapják. Az osztály beállíthatja az alap tárgyat/tartalmat (`$defaultSubject`, `$defaultHtmlContent`, `$defaultTextContent`), feladót (`$defaultFromName/Email`), alap címzetteket (`getDefaultRecipients()`), és hogy mi szerkeszthető az adminban (`isToEditable()`, `isCcEditable()`, `isBccEditable()`, `isSenderEditable()`). A `#[TemplateVar]`-ral jelölt getterek a szerkesztőben beszúrható változók (`%%nev%%`); az `alterEmail(Email $email)` az utolsó pillanatban módosíthatja a levelet.

Ha a típushoz még nincs `EmailTemplate` rekord, a `Helper\TemplateTypeManager` létrehozza (nyelvenként `EmailTemplateTranslation`: tárgy, szöveg, HTML), amit az `EmailTemplateAdmin` szerkeszt.

### Küldés

```php
use Hgabka\EmailBundle\Helper\MessageSender;

$messageSender->sendTemplateMail(ContactEmailTemplateType::class, [
    'formData' => $data,           // a type setter-einek paraméterei (setFormData)
]);                                 // sendTemplateMail($class, $params = [], $sendParams = [], $locale = null)

// sorba állítás (opcionális időzítéssel):
$messageSender->enqueueTemplateMessage(ContactEmailTemplateType::class, ['formData' => $data], [], null, new \DateTime('+1 hour'));
```

`sendTemplateMail()` azonnal küld (vagy `force_queueing` esetén sorba tesz), `enqueueTemplateMessage()` mindig a `email_queue`-ba. A levél összeállítását a `Helper\MailBuilder::createTemplateMessage()` végzi, amit a következő események vesznek körül (`Event\MailBuilderEvents`): `SET_DEFAULT_SENDER`, `SET_DEFAULT_RECIPIENT` (alap feladó/címzett felülírása), `BuildTemplateMailEvent`, `BuildMessageMailEvent`; a küldésnél `MailSenderEvents`, `MailerEvent`, `MailExceptionEvent`, `MailRecipientEvent`.

### Címzett típusok

A `Model\RecipientTypeInterface` implementációi (`Recipient\*`: `GeneralRecipientType`, `DefaultRecipientType`, feliratkozók stb.) a sablonhoz/üzenethez rendelhető címzett-forrásokat adják (`hg_email.email_template_recipient_type`, `hg_email.message_recipient_type` tagek). Sajátot a `AbstractRecipientType` / `AbstractEmailTemplateRecipientType` / `AbstractMessageRecipientType` ősből érdemes származtatni (`getRecipients()`, `addFormFields()`, `getParams()`, …).

## Layout

Az `EmailLayout` (nyelvenként szerkeszthető, `editable_layouts`) vagy a `layout_file` adja a levelek keretét. A layout változói a `Model\LayoutVarInterface` implementációi (`hg_email.layout_var` tag); beépítettek: `ContentLayoutVar`, `SubjectLayoutVar`, `SenderNameLayoutVar`, `SenderEmailLayoutVar`, `RecipientNameLayoutVar`, `RecipientEmailLayoutVar`. A CSS beégetése (inline) a `twig/cssinliner-extra`-val történik.

## Üzenetek és feliratkozók

- `Message` (+ `MessageTranslation`) – hírlevél: tárgy, tartalom, feladó, csatolmányok, státusz (`Enum\MessageStatusEnum`), `MessageSendList` – kiküldési lista.
- `MessageList` – feliratkozási listák; `MessageSubscriber` – feliratkozók (`MessageListSubscription` a kapcsolat).
- `Helper\SubscriptionManager` – `createSubscription($email, $name, $locale, $lists)`, `deleteSubscription()`, `addSubscriberToLists()`, `generateSubscriberToken()`, `getListChoices()`, …
- Üzenet-változók (`Model\MessageVarInterface`, tag: `hg_email.message_var`): beépítettek az `UnsubscribeLinkMessageVar`, `UnsubscribeUrlMessageVar`, `WebversionMessageVar`.
- `Controller\MessageController` – `/messages/…`: webverzió, leiratkozás.
- Adminok: `EmailTemplateAdmin`, `EmailLayoutAdmin`, `MessageAdmin`, `MessageListAdmin`, `SubscriberAdmin`; `EmailVoter` a hozzáféréshez.

## Queue és cron

A kiküldést két parancs végzi, ezeket crontabból futtasd:

| Parancs | Leírás |
|---|---|
| `hgabka:email:send-emails` | az `email_queue` (sablonlevelek) kiküldése |
| `hgabka:email:send-messages` | a `message_queue` (hírlevelek) kiküldése |

Futásonként legfeljebb `send_limit` levél megy ki; hibás küldést `max_retries`-ig próbál újra; a kiküldött üzeneteket `delete_sent_messages_after` nap után törli. (`Helper\QueueManager`, `Helper\MessageSender`, `Entity\EmailQueue/MessageQueue`, `Enum\QueueStatusEnum`.)

Naplózás: `Logger\EmailLogger` (adatbázis, `EmailLog`) és `Logger\MessageLogger` (fájl, `log_path`). A bounce-olt levelek feldolgozását a `Helper\BounceChecker` + `MailboxReader` végzi a `bounce_checking.account` postaládából.

## Twig

Az `EmailTwigExtension` az admin űrlapokhoz ad függvényeket: `render_template_usable_vars`, `render_message_usable_vars`, `render_layout_usable_vars` (beszúrható változók listája), `render_template_recipient_selector`, `render_message_recipient_selector`, `render_subscriber_lists`.

## Headless JSON API

Opt-in: az útvonalakat a kívánt prefixszel kell importálni.

```yaml
hgabka_email_api:
    resource: '@HgabkaEmailBundle/Resources/config/routing_api.yaml'
    prefix: /api/v1
```

| Végpont | Válasz |
| --- | --- |
| `GET /newsletter/lists/{locale}` | a publikus listák: `{locale, lists: [{id, name, default}]}` |
| `POST /newsletter/subscribe` | JSON: `{email, name?, locale?, lists?, website?}`, válasz 202 |
| `POST /newsletter/unsubscribe` | JSON: `{token, list?}`, válasz 202 |

```bash
composer require symfony/rate-limiter   # az író végpontokhoz kötelező
```

```yaml
hgabka_email:
    api:
        rate_limit: {limit: 5, interval: '1 hour'}   # IP címenként, ez az alapérték
```

- A `website` mező csapda a robotoknak: az űrlapon rejtett és üres.
- A `lists` csak `editable_lists: true` mellett számít, egyébként az alapértelmezett lista.
- **Nincs megerősítő e-mail (double opt-in)**: bárki feliratkoztathat bármilyen címet, a korlát csak a tömeges visszaélést fékezi.
- Proxy vagy frontend szerver mögött a `framework.trusted_proxies` beállítása kell, különben minden látogató egy IP címnek látszik.

Ha a node-bundle (8.24) is telepítve van, a végpontok bekerülnek a `GET /openapi.json` leírásba, a hibák JSON-ok és a válaszok sütimentesek.

## Tesztek

A `require-dev` tartalmazza a szükséges csomagokat, a hgabka bundle-ök repóit a `composer.json` `repositories` szekciója adja, így a bundle önmagában is telepíthető és tesztelhető (a `git@github.com:...` url-ekhez SSH kulcs kell, kulcs nélkül cseréld őket `https://github.com/...`-ra):

```bash
composer install
vendor/bin/phpunit
```

## 8.2.0: `\DateTimeImmutable` (nem visszafelé kompatibilis)

A Doctrine DBAL 4.6 elavultnak jelölte a módosítható `datetime` típust, ezért a mezők `datetime_immutable` típusúak lettek (az SQL oszloptípus ugyanaz, migráció nem kell). A getter `\DateTimeImmutable`-t ad, a setter ilyet vár:

- `Entity\Message`: `getSendAt()`/`setSendAt()`, `getSentAt()`/`setSentAt()`;
- `Entity\EmailQueue`: `getSendAt()`/`setSendAt()`;
- a `createdAt`/`updatedAt` mezők a `hgabka/utils-bundle` `TimestampableEntity` trait-jéből jönnek (minden entitásnál).

A `hgabka/utils-bundle` és a `hgabka/media-bundle` minimum verziója `^8.2`.

## 8.3.0: visszatérési típusok (a recipient-típus hierarchiában is)

- A korábban típus nélküli metódusok kb. fele natív visszatérési típust kapott (178 → 85 típus nélküli), köztük a `RecipientTypeInterface`, a `MessageRecipientTypeInterface`, az `AbstractRecipientType`, az `AbstractMessageRecipientType` és a bundle saját recipient-típusai (`GeneralRecipientType`, `DefaultRecipientType`, `SubscribersMessageRecipientType`). **Aki saját recipient-típust ír (az interfészeket implementálja vagy az absztrakt osztályokat örökli), annak a felülírt metódusoknak is kompatibilis visszatérési típust kell adnia:** `getName(): string`, `getTitle(): string`, `isPublic(): bool`, `addFormFields(): void`, `getParams(): ?array`, `getParamDefaults(): array`, `getStaticParams(): array`, `getStaticParam(): mixed`, `setStaticParams(): static`, `setParams(): void`, `setManager(): void`, `setPriority(): void`, `getPriority(): ?int`, `getRecipients(): array`, `getRecipientCount(): int`, `getFormTemplate(): ?string`, `computeRecipients(): array|string` (az absztrakt `computeRecipients()`), `getMessageVariables(): array`, `getVariableValues(): array`, `alterHtmlBody(): string`; `MessageVarInterface::setPriority(): static`. A hgabka projektekben (portfolio, bap-sf8, autowallis-sf8, tranzit-sf8) ezek a felülírások már típusosak voltak, tehát nem kellett módosítani őket.
- `AbstractRecipientType::addFormFields()` már nem ad vissza értéket (korábban `return $formBuilder;`, amit senki sem használt).
- A típusok a docblockokból és a kódból jönnek, de csak ahol a PHPStan (9-es szint, Doctrine-bővítménnyel), a bundle tesztjei és az öt projekt tesztjei nem találtak ellentmondást.

## 8.4.0: PHP 8.4 és típusos property-k

- Minimum PHP 8.4.
- Az osztályok property-i natív típust kaptak (ahol a kód ezt megengedi), a konstruktorban csak értékül adott paraméterek konstruktor-promóciót.
- BC: ha egy osztály felülír egy ilyen property-t, a felülíró deklarációnak ugyanazt a típust kell viselnie (a PHP property-típusok invariánsak). Minimum `hgabka/utils-bundle` ^8.5.

## 8.5.0: natív típusok a visszatérési értékeken, paramétereken, property-ken

- Újabb natív visszatérési típusok (a kódból, PHPStan-nal levezetve), paramétertípusok (a nem felülírt metódusokon) és property-típusok.
- BC: ha egy osztály felülír egy ilyen metódust vagy property-t, a deklarációnak kompatibilisnek kell lennie (a property-típusok invariánsak). Minimum `hgabka/utils-bundle` ^8.6.

## 8.6.0: paramétertípusok az öröklési családokon

- A bundle-ek belső felülírási családjainak paraméterei egyszerre kaptak natív típust (a tagok docblockjából), néhány metódus visszatérési típusa is (`LayoutVarInterface::getValue(): ?string`, `getI18nPrefix(): string`).
- BC: a felülíró osztályok paraméterei nem lehetnek szűkebbek a szülőnél. Minimum `hgabka/utils-bundle` ^8.7.

## 8.7.0: típusos osztálykonstansok és további típusok

- Minden literális értékű osztálykonstans natív típust kapott (`public const string X = ...`, PHP 8.3+).
- További visszatérési, paraméter- és property-típusok (PHPStan-nal levezetve, a docblockokból és az alapértékekből).
- BC: ha egy osztály felülír egy típusos konstanst, a típusnak egyeznie vagy szűkebbnek kell lennie; a felülíró metódusok paramétere nem lehet szűkebb a szülőnél. Minimum `hgabka/utils-bundle` ^8.8.

## 8.8.0: további típusok, hibajavítások

- `MailboxReader`: az `imap_*` szignatúrák szerinti típusok; üres találatnál nem `null`-t ad vissza (`: array`), a kapcsolatot a tárolás előtt ellenőrzi.
- **A `bounce_checking.account.*` beállítások (host, port, user, pass, type) mostantól ténylegesen eljutnak a `MailboxReader`-hez** (az extension eddig az `account` szint nélkül olvasta őket, így a pattogás-ellenőrzés sosem kapott adatot).
- `RecipientManager`, `SubscriptionManager`: típusok; ismeretlen címzett-típusnál nem `clone null`, hanem kivétel; `sendTemplateMail()` a sorba állításnál az üzenetek számát adja (`int|false`); `webversionAction()` érvénytelen levélnél 404-et ad.
- BC: lásd a fentieket; a felülíró metódusok paramétere nem lehet szűkebb a szülőnél. Minimum `hgabka/utils-bundle` ^8.9.
- BC: a `MessageSender` halott, működésképtelen metódusai törölve: `sendMessage()`, `sendMessages()`, `getRecipientsForMessage()`, `getListsForMessage()`, `getListRecipientsForMessage()`, `getDefinedListRecipients()`, `getDefinedRecipientLists()`, `getTos()` (a `Message::getTo()`/`getToType()` már nem létezett; az éles küldés a `sendMessageQueue()`/`QueueManager` úton megy).

## 8.8.1

- Több szolgáltatásosztály `readonly class` lett; `switch` helyett `match`/`if` (`EmailVoter`, twig prepend).

## 8.9.4

- Nincs funkcionális változás: a bundle-ök közös verziót kaptak. Minimum: `hgabka/utils-bundle` ^8.9.4, `hgabka/media-bundle` ^8.9.4.

## 8.10.0

- Kódkarbantartás: PHPStan 5-7. szint hibamentes, a Sonata `renderWithExtraParams()` helyett `render()`, importok, `new` zárójelek nélkül.

## 8.11.0

- A fordítható entitások (`EmailLayout`, `EmailTemplate`, `Message`, `MessageList`) és fordításaik típusosak (`@implements TranslatableInterface<XTranslation>`, `TranslationInterface<X>`): a `$translations` `Collection`, a fordítások `$translatable` property-je a konkrét entitás típusú. A megszűnt `Hgabka\UtilsBundle\Entity\TranslatableTrait` helyett a `Traits\TranslatableTrait` használatos. A `MessageList` konstruktora inicializálja a fordításokat, és megkapta a hiányzó `getTranslationEntityClass()` metódust (a `translate()` eddig hibára futott rajta). Követelmény: `hgabka/utils-bundle` ^8.12.0.

## 8.12.0

- Új: `MailBuilder::renderTemplate()`: a sablon tárgyának, törzsének, szöveges részének és layoutjának összeállítása egy helyen. A `createTemplateMessage()` ezt hívja (a levél ugyanaz, mint eddig), és erre épülhet az előnézet is, ezért az előnézet nem térhet el a kiküldött levéltől.
- Javítás: az `EmailLayoutTranslation` `$translatable` és `$name` property-jének nem volt alapértéke, ezért kódból új layout-fordítás létrehozása (`$layout->translate('hu')`) `Error`-ral elszállt.
- Új: `TemplateVar` `sample` paramétere (`#[TemplateVar(label: 'Rendelésszám', placeholder: 'order_number', sample: 'ABC-1234')]`) és `EmailTemplateTypeInterface::getSampleValues()` (az `AbstractEmailTemplateType` `null`-t ad): a változó értéke előnézetben, ahol nincs valódi adat (rendelés, felhasználó). A getterek, amelyek adatot igényelnek, előnézetben nem hívódnak.
- Új: `Helper\TemplateSampleValues::resolve()`: a típus változóinak előnézeti értéke, ebben a sorrendben: `getSampleValues()`, a `sample` attribútum, végül a változó címkéje `«Rendelésszám»` alakban (a megadott nyelvre fordítva). A `getVariables()` kimenete csak annyiban változik, hogy a megadott `sample` bekerül a változó adatai közé.
- BC: aki közvetlenül az `EmailTemplateTypeInterface`-t implementálja (az `AbstractEmailTemplateType` helyett), az új `getSampleValues()` metódust is meg kell, hogy írja (`return null;`). A projektjeink típusai az absztrakt osztályból öröklődnek, ezért nem érintettek.
- Új: **Előnézet** gomb a levélsablon és a levélsablon-keret (layout) szerkesztőjében. A szerkesztő azt látja, ami a képernyőn van, a mentetlen módosításokat is: a gomb az űrlap értékeit (tárgy, HTML, szöveg, feladó, a választott layout) elküldi a `preview` útvonalnak, a válasz egy modalban jelenik meg. Nyelvváltó, asztali/mobil szélesség, HTML és szöveges rész külön fülön; a tárgy, a feladó és a címzett a levél fölött. A változók helye `«kiemelve»` látszik (lásd a mintaértékeket fent), a layout `cid:` képei (pl. a fejléc logó) beágyazva jelennek meg. Az előnézet semmit nem ment: a sablon és a layout a postolt értékekből épül, nem kerül az adatbázisba (`Helper\TemplatePreview`). A levél a valódi küldés kódjával készül (`MailBuilder::renderTemplate()`), ezért nem térhet el a kiküldöttől. A modal `iframe`-je `sandbox`-olt (szkript, űrlap, navigáció nélkül), a végpont csak XHR-t fogad és `edit` jogot kér.
- Új: `BuildTemplateMailEvent::isPreview()`: a `BUILD_TEMPLATE_MAIL` listenerek tudhatják, hogy előnézetről van szó (mintaadatokkal, a levél nem megy el); ha egy listener valódi adatot vár vagy mellékhatása van, kihagyhatja.
- Új: `MailBuilder::getTemplateSender()` és `createFromToParams()` (a feladó meghatározása és a feladó/címzett változók, eddig a `createTemplateMessage()`-ben).
- Javítás: üres tárgyú sablonnál a `renderTemplate()`/`createTemplateMessage()` `TypeError`-ral elszállt (`Email::subject(null)`), most üres tárgyú levelet ad.
- A gomb a `bundles/hgabkaemail/js/mail_preview.js` és a `css/template_edit.css` fájlokat használja: frissítés után `bin/console assets:install` kell, ha a projekt nem szimlinkeli az asseteket.
- Új: **Teszt-levél küldése** az előnézet ablakában (levélsablonnál): egy címre elküldi a levelet a mintaadatokkal és a szerkesztő képernyőjén lévő, mentetlen értékekkel, hogy a kinézet valódi levelezőben is megnézhető legyen. A mező az admin saját email címével indul. A levél a feladó sablon szerinti feladójával megy, a tárgya `[TESZT]`-tel kezdődik (nyelvenként fordítható: `hg_email.preview.test_prefix`), van `X-Hgabka-Test-Mail: 1` fejléce, és csak a megadott címre megy (nincs Cc/Bcc). A beágyazott képek is a levélben vannak, a sablon csatolmányai és a típus `alterEmail()`-je nincs benne (ahhoz valódi adat kell). A `BUILD_TEMPLATE_MAIL` listenerek `isPreview()`-val tudhatják, hogy nem éles levélről van szó. A fejlesztői átirányítás (`RedirectMailerListener`) erre is érvényes. Útvonal: `preview_testmail` (POST, XHR, `edit` jog); érvénytelen cím, üres sablon (az adott nyelven se HTML, se szöveg) 422, a küldés hibája 502 (a részletek a naplóban).
- Új: `Helper\TemplatePreview::createTestMail()`.
- Új: a kampányüzenet **Webverzió** gombja (a listában) az admin oldalán nyílik meg: a levél egy sandboxolt keretben, fölötte nyelvváltó (azok a nyelvek, amelyeken az üzenetnek van tartalma), asztali/mobil szélesség, valamint a feladó, a (minta) címzett és a tárgy. A nyelv a `?locale=` paraméterből jön (ha az üzenetnek nincs tartalma azon a nyelven, az szerkesztő nyelvére, majd az első elérhetőre esik vissza), `?raw=1`-gyel a levél önmagában jön, mint eddig. Az előnézet nem hoz létre üres fordítást az üzeneten. Az eddig üresen maradó (sorból képzett) változók mintát kapnak: a leiratkozó cím `#`, a leiratkozó link `<a href="#">…</a>`, a címzett-típusok változói és az egyéb üres változók `«címke»` alakban. (`Helper\TemplatePreview::previewMessage()`, `getMessageLocales()`, `MailBuilder::getMessagePreviewVars()`.)
- Új: `createMessageMail()` `$parameters['final_vars']` kulcsa: az itt megadott változók az üzenet változói *után* kerülnek be, így felülírják azokat. Eddig a `$parameters['vars']` értékeit az üzenet sorból képzett változói (leiratkozó cím/link) üres értékkel felülírták, így a teszt-levélben (`testmailAction`) a leiratkozó link üres maradt; a teszt-levél most `final_vars`-t használ, és sablon szerinti mintát kap.
- Javítás: **`MessageTranslation::setContentText()` a `contentHtml`-t írta felül** (elgépelés). A szöveges rész ezért sosem mentődött el (a szerkesztő űrlapon a `contentText` a `contentHtml` előtt jön, így a HTML megmaradt, a szöveges rész viszont üres): a kampány szöveges részét a `auto_create_text_parts` (alapból bekapcsolva) a HTML-ből állította elő. A javítás után a beírt szöveges rész mentődik, és ha nem üres, az megy ki. A meglévő, üres szöveges részű üzenetek változatlanok. A kikapcsolt `auto_create_text_parts`-szal futó projekteknél eddig szöveges rész nélkül mentek a levelek.
- Javítás: a `List-Unsubscribe` fejléc csak érvényes címmel kerül a levélbe (a `#` mintaérték nem).

## 8.12.1

- Javítás: az előnézet és a webverzió nyelvválasztóján a „HU” és „EN” helyett a nyelv neve áll, a Symfony Intl szerint, az admin nyelvén és nagy kezdőbetűvel („Magyar”, „Angol”; angol admin mellett „Hungarian”, „English”). Ahol a nyelvnek nincs neve, a kód marad. A JSON válaszok új `localeNames` kulcsot kaptak (`TemplatePreview::localeNames()`), a `locales` változatlan.
- Javítás: az előnézet kerete (modal és webverzió-oldal) a méretét a saját `style` attribútumából kapja, nem a `template_edit.css`-ből, így a böngésző gyorsítótárában maradt régi CSS mellett sem lesz 300×150 pixeles (a CSS-nek nincs verziószáma: bundle-frissítés után egyszeri Ctrl+F5 az egyéb új szabályokhoz kell).
- Javítás: a mobil nézet most valóban mobilnak mutatja a levelet. A levelezők telefonon az `(max-device-width: …)` szabályokra a telefon szélességével válaszolnak, egy asztali böngészőben viszont a keret erre a monitor szélességét adná, ezért a szűk keretben sosem érvényesült a levél összeugró (mobil) elrendezése. Az előnézet a keretben az eszköz-szélesség (`min/max-device-width`, `-height`) szabályokat a keret méretére értelmezi. A gomb `title`-je (`hg_email.preview.mobile_title`) ezt elmondja. A megjelenítés a levélben lévő szabályokat használja: ha a levél sablonja nem ad mobil elrendezést (nincs `@media`, rögzített `width` attribútumok), az előnézet is szűk kereten vágott vagy görgethető levelet mutat, mint egy valódi telefon.

## 8.13.0

- Új: a levélsor parancsai (`hgabka:email:send-emails`, `hgabka:email:send-messages`) `#[AsCronJob]` jelölést kaptak (`* * * * *`), a `hgabka/cron-bundle` futtathatja őket. **Alapból ki vannak kapcsolva**: a projektek különbözőképp kezelik a sort (saját timer, worker), és egy második küldő minden levelet kétszer küldene el. A projekt a cron-bundle konfigurációjában kapcsolja be (`hgabka_cron: jobs: { 'hgabka:email:send-emails': true }`). A jelölések leírása fordítási kulcs (`hg_email.cron.send_emails`, `hg_email.cron.send_messages`), magyar és angol fordítással. A cron-bundle nélkül a jelölés nem csinál semmit. Követelmény: `hgabka/utils-bundle` ^8.15.0.

## 8.14.0

- Headless API: hírlevél listák, feliratkozás és leiratkozás (lásd [Headless JSON API](#headless-json-api)).

## 8.14.2

- Az időzített feladatok rövid, fordítható címet kaptak, ezt mutatja a `hgabka/cron-bundle` adminja a parancsnév helyett. A `hgabka/utils-bundle` 8.23 vagy újabb kell.

## Licenc

MIT, lásd: [LICENSE](LICENSE).
