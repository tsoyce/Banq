<?php

namespace App\Support\Reference;

use App\Support\CurrencyInfo;

/**
 * A180 · Справочник стран для автозаполнения карточки страны в админке.
 * По ISO-коду — всё, что можно знать заранее: названия и падежи, валюта и её знак, валюты вкладов,
 * язык, часовой пояс, телефонный код, регулятор, центробанк, система гарантирования вкладов (с лимитами — где они общеизвестны).
 * Данные — открытые (сайты центробанков и фондов); это подсказка, а не истина: после подстановки всё правится руками.
 * Формат строки: [название, родительный, предложный, по-английски, на языке страны, валюта, часовой пояс, тел. код,
 *   'lang' => язык, 'reg' => регулятор | 'cb' (= центробанк), 'cb' => центробанк, 'dg' => гарантирование, 'cur' => доп. валюты вкладов].
 */
final class CountryCatalog
{
    private const EU = 100_000;

    /** @return array<string, array> код → строка справочника */
    private static function rows(): array
    {
        $eu = fn (int $l = self::EU) => ['savings' => $l, 'term' => $l, 'demand' => $l, 'foreign' => $l];
        $all = fn (int $l) => ['savings' => $l, 'term' => $l, 'demand' => $l, 'foreign' => $l];
        $o = fn (string $short, string $name, ?string $url = null, ?array $limits = null) => array_filter(['short' => $short, 'name' => $name, 'url' => $url, 'limits' => $limits]);

        return [
            // ── Центральная Азия и СНГ
            'KZ' => ['Казахстан', 'Казахстана', 'в Казахстане', 'Kazakhstan', 'Қазақстан', 'KZT', 'Asia/Almaty', '+7', 'lang' => 'ru', 'cur' => ['RUB', 'CNY'],
                'reg' => $o('АРРФР', 'Агентство РК по регулированию и развитию финансового рынка', 'https://www.gov.kz/memleket/entities/ardfm'),
                'cb' => $o('НБРК', 'Национальный Банк Казахстана', 'https://nationalbank.kz'),
                'dg' => $o('КФГД', 'Казахстанский фонд гарантирования депозитов', 'https://kdif.kz', ['savings' => 20_000_000, 'term' => 10_000_000, 'demand' => 10_000_000, 'foreign' => 5_000_000])],
            'UZ' => ['Узбекистан', 'Узбекистана', 'в Узбекистане', 'Uzbekistan', 'Oʻzbekiston', 'UZS', 'Asia/Tashkent', '+998', 'lang' => 'uz', 'cur' => ['RUB'], 'reg' => 'cb',
                'cb' => $o('ЦБ РУз', 'Центральный банк Республики Узбекистан', 'https://cbu.uz'),
                'dg' => $o('ФГВГБ', 'Фонд гарантирования вкладов граждан в банках')],
            'KG' => ['Кыргызстан', 'Кыргызстана', 'в Кыргызстане', 'Kyrgyzstan', 'Кыргызстан', 'KGS', 'Asia/Bishkek', '+996', 'lang' => 'ru', 'cur' => ['RUB', 'KZT'], 'reg' => 'cb',
                'cb' => $o('НБКР', 'Национальный банк Кыргызской Республики', 'https://www.nbkr.kg'),
                'dg' => $o('АЗД', 'Агентство по защите депозитов Кыргызской Республики', 'https://www.deposit.kg')],
            'TJ' => ['Таджикистан', 'Таджикистана', 'в Таджикистане', 'Tajikistan', 'Тоҷикистон', 'TJS', 'Asia/Dushanbe', '+992', 'lang' => 'tg', 'cur' => ['RUB'], 'reg' => 'cb',
                'cb' => $o('НБТ', 'Национальный банк Таджикистана', 'https://nbt.tj'),
                'dg' => $o('ФССФЛ', 'Фонд страхования сбережений физических лиц')],
            'TM' => ['Туркменистан', 'Туркменистана', 'в Туркменистане', 'Turkmenistan', 'Türkmenistan', 'TMT', 'Asia/Ashgabat', '+993', 'lang' => 'tk', 'reg' => 'cb',
                'cb' => $o('ЦБТ', 'Центральный банк Туркменистана', 'https://www.cbt.tm')],
            'RU' => ['Россия', 'России', 'в России', 'Russia', 'Россия', 'RUB', 'Europe/Moscow', '+7', 'lang' => 'ru', 'cur' => ['CNY'], 'reg' => 'cb',
                'cb' => $o('Банк России', 'Центральный банк Российской Федерации', 'https://www.cbr.ru'),
                'dg' => $o('АСВ', 'Агентство по страхованию вкладов', 'https://www.asv.org.ru', $all(1_400_000))],
            'BY' => ['Беларусь', 'Беларуси', 'в Беларуси', 'Belarus', 'Беларусь', 'BYN', 'Europe/Minsk', '+375', 'lang' => 'ru', 'cur' => ['RUB', 'CNY'], 'reg' => 'cb',
                'cb' => $o('НББ', 'Национальный банк Республики Беларусь', 'https://www.nbrb.by'),
                'dg' => $o('АГВ', 'Агентство по гарантированному возмещению банковских вкладов (депозитов) физических лиц')],
            'AM' => ['Армения', 'Армении', 'в Армении', 'Armenia', 'Հայաստան', 'AMD', 'Asia/Yerevan', '+374', 'lang' => 'hy', 'cur' => ['RUB'], 'reg' => 'cb',
                'cb' => $o('ЦБА', 'Центральный банк Республики Армения', 'https://www.cba.am'),
                'dg' => $o('ФГВВ', 'Фонд гарантирования возмещения вкладов', 'https://www.adgf.am')],
            'AZ' => ['Азербайджан', 'Азербайджана', 'в Азербайджане', 'Azerbaijan', 'Azərbaycan', 'AZN', 'Asia/Baku', '+994', 'lang' => 'az', 'cur' => ['RUB'], 'reg' => 'cb',
                'cb' => $o('ЦБА', 'Центральный банк Азербайджанской Республики', 'https://www.cbar.az'),
                'dg' => $o('ФСВ', 'Фонд страхования вкладов Азербайджана', 'https://www.adif.az')],
            'GE' => ['Грузия', 'Грузии', 'в Грузии', 'Georgia', 'საქართველო', 'GEL', 'Asia/Tbilisi', '+995', 'lang' => 'ka', 'reg' => 'cb',
                'cb' => $o('НБГ', 'Национальный банк Грузии', 'https://nbg.gov.ge'),
                'dg' => $o('АСД', 'Агентство страхования депозитов Грузии', null, $all(30_000))],
            'UA' => ['Украина', 'Украины', 'в Украине', 'Ukraine', 'Україна', 'UAH', 'Europe/Kyiv', '+380', 'lang' => 'uk', 'reg' => 'cb',
                'cb' => $o('НБУ', 'Национальный банк Украины', 'https://bank.gov.ua'),
                'dg' => $o('ФГВФЛ', 'Фонд гарантирования вкладов физических лиц', 'https://www.fg.gov.ua')],
            'MD' => ['Молдова', 'Молдовы', 'в Молдове', 'Moldova', 'Moldova', 'MDL', 'Europe/Chisinau', '+373', 'lang' => 'ro', 'reg' => 'cb',
                'cb' => $o('НБМ', 'Национальный банк Молдовы', 'https://www.bnm.md'),
                'dg' => $o('ФГВБС', 'Фонд гарантирования вкладов в банковской системе', 'https://www.fgdsb.md')],
            'MN' => ['Монголия', 'Монголии', 'в Монголии', 'Mongolia', 'Монгол Улс', 'MNT', 'Asia/Ulaanbaatar', '+976', 'lang' => 'mn', 'reg' => 'cb',
                'cb' => $o('Монголбанк', 'Банк Монголии', 'https://www.mongolbank.mn'),
                'dg' => $o('DICOM', 'Корпорация страхования депозитов Монголии', 'https://www.dicom.mn')],

            // ── Ближний Восток
            'TR' => ['Турция', 'Турции', 'в Турции', 'Türkiye', 'Türkiye', 'TRY', 'Europe/Istanbul', '+90', 'lang' => 'tr',
                'reg' => $o('BDDK', 'Агентство по банковскому регулированию и надзору', 'https://www.bddk.org.tr'),
                'cb' => $o('ЦБРТ', 'Центральный банк Турецкой Республики', 'https://www.tcmb.gov.tr'),
                'dg' => $o('TMSF', 'Фонд страхования сбережений вкладчиков', 'https://www.tmsf.org.tr')],
            'AE' => ['ОАЭ', 'ОАЭ', 'в ОАЭ', 'United Arab Emirates', 'الإمارات', 'AED', 'Asia/Dubai', '+971', 'lang' => 'ar', 'reg' => 'cb',
                'cb' => $o('ЦБ ОАЭ', 'Центральный банк Объединённых Арабских Эмиратов', 'https://www.centralbank.ae')],
            'SA' => ['Саудовская Аравия', 'Саудовской Аравии', 'в Саудовской Аравии', 'Saudi Arabia', 'السعودية', 'SAR', 'Asia/Riyadh', '+966', 'lang' => 'ar', 'reg' => 'cb',
                'cb' => $o('SAMA', 'Центральный банк Саудовской Аравии', 'https://www.sama.gov.sa')],
            'QA' => ['Катар', 'Катара', 'в Катаре', 'Qatar', 'قطر', 'QAR', 'Asia/Qatar', '+974', 'lang' => 'ar', 'reg' => 'cb',
                'cb' => $o('QCB', 'Центральный банк Катара', 'https://www.qcb.gov.qa')],
            'IL' => ['Израиль', 'Израиля', 'в Израиле', 'Israel', 'ישראל', 'ILS', 'Asia/Jerusalem', '+972', 'lang' => 'he', 'reg' => 'cb',
                'cb' => $o('Банк Израиля', 'Банк Израиля', 'https://www.boi.org.il')],
            'EG' => ['Египет', 'Египта', 'в Египте', 'Egypt', 'مصر', 'EGP', 'Africa/Cairo', '+20', 'lang' => 'ar', 'reg' => 'cb',
                'cb' => $o('ЦБЕ', 'Центральный банк Египта', 'https://www.cbe.org.eg')],

            // ── Азия
            'CN' => ['Китай', 'Китая', 'в Китае', 'China', '中国', 'CNY', 'Asia/Shanghai', '+86', 'lang' => 'zh',
                'reg' => $o('NFRA', 'Национальное управление по регулированию финансов', 'https://www.nfra.gov.cn'),
                'cb' => $o('НБК', 'Народный банк Китая', 'http://www.pbc.gov.cn'),
                'dg' => $o('Страхование вкладов', 'Система страхования депозитов КНР', null, $all(500_000))],
            'HK' => ['Гонконг', 'Гонконга', 'в Гонконге', 'Hong Kong', '香港', 'HKD', 'Asia/Hong_Kong', '+852', 'lang' => 'zh', 'reg' => 'cb',
                'cb' => $o('HKMA', 'Валютное управление Гонконга', 'https://www.hkma.gov.hk'),
                'dg' => $o('DPS', 'Система защиты депозитов Гонконга', 'https://www.dps.org.hk', $all(800_000))],
            'KR' => ['Южная Корея', 'Южной Кореи', 'в Южной Корее', 'South Korea', '대한민국', 'KRW', 'Asia/Seoul', '+82', 'lang' => 'ko',
                'reg' => $o('FSS', 'Служба финансового надзора', 'https://www.fss.or.kr'),
                'cb' => $o('Банк Кореи', 'Банк Кореи', 'https://www.bok.or.kr'),
                'dg' => $o('KDIC', 'Корейская корпорация страхования депозитов', 'https://www.kdic.or.kr', $all(100_000_000))],
            'JP' => ['Япония', 'Японии', 'в Японии', 'Japan', '日本', 'JPY', 'Asia/Tokyo', '+81', 'lang' => 'ja',
                'reg' => $o('FSA', 'Агентство финансовых услуг Японии', 'https://www.fsa.go.jp'),
                'cb' => $o('Банк Японии', 'Банк Японии', 'https://www.boj.or.jp'),
                'dg' => $o('DICJ', 'Корпорация страхования депозитов Японии', 'https://www.dic.go.jp', $all(10_000_000))],
            'IN' => ['Индия', 'Индии', 'в Индии', 'India', 'भारत', 'INR', 'Asia/Kolkata', '+91', 'lang' => 'hi', 'reg' => 'cb',
                'cb' => $o('RBI', 'Резервный банк Индии', 'https://www.rbi.org.in'),
                'dg' => $o('DICGC', 'Корпорация страхования депозитов и гарантирования кредитов', 'https://www.dicgc.org.in', $all(500_000))],
            'SG' => ['Сингапур', 'Сингапура', 'в Сингапуре', 'Singapore', 'Singapore', 'SGD', 'Asia/Singapore', '+65', 'lang' => 'en', 'reg' => 'cb',
                'cb' => $o('MAS', 'Денежно-кредитное управление Сингапура', 'https://www.mas.gov.sg'),
                'dg' => $o('SDIC', 'Сингапурская корпорация страхования депозитов', 'https://www.sdic.org.sg', $all(100_000))],
            'TH' => ['Таиланд', 'Таиланда', 'в Таиланде', 'Thailand', 'ประเทศไทย', 'THB', 'Asia/Bangkok', '+66', 'lang' => 'th', 'reg' => 'cb',
                'cb' => $o('Банк Таиланда', 'Банк Таиланда', 'https://www.bot.or.th'),
                'dg' => $o('DPA', 'Агентство защиты депозитов Таиланда', 'https://www.dpa.or.th', $all(1_000_000))],
            'VN' => ['Вьетнам', 'Вьетнама', 'во Вьетнаме', 'Vietnam', 'Việt Nam', 'VND', 'Asia/Ho_Chi_Minh', '+84', 'lang' => 'vi', 'reg' => 'cb',
                'cb' => $o('ГБВ', 'Государственный банк Вьетнама', 'https://www.sbv.gov.vn')],
            'ID' => ['Индонезия', 'Индонезии', 'в Индонезии', 'Indonesia', 'Indonesia', 'IDR', 'Asia/Jakarta', '+62', 'lang' => 'id',
                'reg' => $o('OJK', 'Служба финансовых услуг Индонезии', 'https://www.ojk.go.id'),
                'cb' => $o('Bank Indonesia', 'Банк Индонезии', 'https://www.bi.go.id'),
                'dg' => $o('LPS', 'Агентство страхования депозитов Индонезии', 'https://www.lps.go.id', $all(2_000_000_000))],
            'MY' => ['Малайзия', 'Малайзии', 'в Малайзии', 'Malaysia', 'Malaysia', 'MYR', 'Asia/Kuala_Lumpur', '+60', 'lang' => 'ms', 'reg' => 'cb',
                'cb' => $o('BNM', 'Банк Негара Малайзия', 'https://www.bnm.gov.my'),
                'dg' => $o('PIDM', 'Корпорация страхования депозитов Малайзии', 'https://www.pidm.gov.my', $all(250_000))],

            // ── Европа (в еврозоне денежную политику ведёт ЕЦБ, здесь — национальный банк)
            'DE' => ['Германия', 'Германии', 'в Германии', 'Germany', 'Deutschland', 'EUR', 'Europe/Berlin', '+49', 'lang' => 'de',
                'reg' => $o('BaFin', 'Федеральное управление финансового надзора', 'https://www.bafin.de'),
                'cb' => $o('Бундесбанк', 'Немецкий федеральный банк', 'https://www.bundesbank.de'),
                'dg' => $o('EdB', 'Фонд компенсации немецких банков', 'https://www.edb-banken.de', $eu())],
            'FR' => ['Франция', 'Франции', 'во Франции', 'France', 'France', 'EUR', 'Europe/Paris', '+33', 'lang' => 'fr',
                'reg' => $o('ACPR', 'Управление пруденциального надзора и урегулирования', 'https://acpr.banque-france.fr'),
                'cb' => $o('Банк Франции', 'Банк Франции', 'https://www.banque-france.fr'),
                'dg' => $o('FGDR', 'Фонд гарантирования депозитов и урегулирования', 'https://www.garantiedesdepots.fr', $eu())],
            'IT' => ['Италия', 'Италии', 'в Италии', 'Italy', 'Italia', 'EUR', 'Europe/Rome', '+39', 'lang' => 'it', 'reg' => 'cb',
                'cb' => $o('Банк Италии', 'Банк Италии', 'https://www.bancaditalia.it'),
                'dg' => $o('FITD', 'Межбанковский фонд защиты депозитов', 'https://www.fitd.it', $eu())],
            'ES' => ['Испания', 'Испании', 'в Испании', 'Spain', 'España', 'EUR', 'Europe/Madrid', '+34', 'lang' => 'es', 'reg' => 'cb',
                'cb' => $o('Банк Испании', 'Банк Испании', 'https://www.bde.es'),
                'dg' => $o('FGD', 'Фонд гарантирования депозитов', 'https://www.fgd.es', $eu())],
            'NL' => ['Нидерланды', 'Нидерландов', 'в Нидерландах', 'Netherlands', 'Nederland', 'EUR', 'Europe/Amsterdam', '+31', 'lang' => 'nl', 'reg' => 'cb',
                'cb' => $o('DNB', 'Банк Нидерландов', 'https://www.dnb.nl'),
                'dg' => $o('DGS', 'Система гарантирования депозитов (DNB)', 'https://www.dnb.nl', $eu())],
            'AT' => ['Австрия', 'Австрии', 'в Австрии', 'Austria', 'Österreich', 'EUR', 'Europe/Vienna', '+43', 'lang' => 'de',
                'reg' => $o('FMA', 'Управление по надзору за финансовым рынком', 'https://www.fma.gv.at'),
                'cb' => $o('OeNB', 'Австрийский национальный банк', 'https://www.oenb.at'),
                'dg' => $o('ESA', 'Einlagensicherung AUSTRIA', 'https://www.einlagensicherung.at', $eu())],
            'CY' => ['Кипр', 'Кипра', 'на Кипре', 'Cyprus', 'Κύπρος', 'EUR', 'Asia/Nicosia', '+357', 'lang' => 'el', 'reg' => 'cb',
                'cb' => $o('ЦБК', 'Центральный банк Кипра', 'https://www.centralbank.cy'),
                'dg' => $o('DPS', 'Схема защиты депозитов Кипра', null, $eu())],
            'LT' => ['Литва', 'Литвы', 'в Литве', 'Lithuania', 'Lietuva', 'EUR', 'Europe/Vilnius', '+370', 'lang' => 'lt', 'reg' => 'cb',
                'cb' => $o('Банк Литвы', 'Банк Литвы', 'https://www.lb.lt'),
                'dg' => $o('IID', 'Страхование депозитов и инвестиций', 'https://www.iidraudimas.lt', $eu())],
            'LV' => ['Латвия', 'Латвии', 'в Латвии', 'Latvia', 'Latvija', 'EUR', 'Europe/Riga', '+371', 'lang' => 'lv', 'reg' => 'cb',
                'cb' => $o('Банк Латвии', 'Банк Латвии', 'https://www.bank.lv'),
                'dg' => $o('Гарантия депозитов', 'Фонд гарантирования депозитов Латвии', null, $eu())],
            'EE' => ['Эстония', 'Эстонии', 'в Эстонии', 'Estonia', 'Eesti', 'EUR', 'Europe/Tallinn', '+372', 'lang' => 'et',
                'reg' => $o('Finantsinspektsioon', 'Финансовая инспекция Эстонии', 'https://www.fi.ee'),
                'cb' => $o('Eesti Pank', 'Банк Эстонии', 'https://www.eestipank.ee'),
                'dg' => $o('Tagatisfond', 'Гарантийный фонд', 'https://www.tagatisfond.ee', $eu())],
            'FI' => ['Финляндия', 'Финляндии', 'в Финляндии', 'Finland', 'Suomi', 'EUR', 'Europe/Helsinki', '+358', 'lang' => 'fi',
                'reg' => $o('FIN-FSA', 'Управление финансового надзора Финляндии', 'https://www.finanssivalvonta.fi'),
                'cb' => $o('Банк Финляндии', 'Банк Финляндии', 'https://www.suomenpankki.fi'),
                'dg' => $o('RVV', 'Управление финансовой стабильности', 'https://www.rahoitusvakausvirasto.fi', $eu())],
            'PL' => ['Польша', 'Польши', 'в Польше', 'Poland', 'Polska', 'PLN', 'Europe/Warsaw', '+48', 'lang' => 'pl',
                'reg' => $o('KNF', 'Комиссия по финансовому надзору', 'https://www.knf.gov.pl'),
                'cb' => $o('НБП', 'Национальный банк Польши', 'https://www.nbp.pl'),
                'dg' => $o('BFG', 'Банковский гарантийный фонд', 'https://www.bfg.pl')],
            'CZ' => ['Чехия', 'Чехии', 'в Чехии', 'Czechia', 'Česko', 'CZK', 'Europe/Prague', '+420', 'lang' => 'cs', 'reg' => 'cb',
                'cb' => $o('ЧНБ', 'Чешский национальный банк', 'https://www.cnb.cz'),
                'dg' => $o('GSFT', 'Гарантийная система финансового рынка', 'https://www.gsft.cz')],
            'RS' => ['Сербия', 'Сербии', 'в Сербии', 'Serbia', 'Србија', 'RSD', 'Europe/Belgrade', '+381', 'lang' => 'sr', 'reg' => 'cb',
                'cb' => $o('НБС', 'Народный банк Сербии', 'https://www.nbs.rs'),
                'dg' => $o('AOD', 'Агентство страхования депозитов', 'https://www.aod.rs')],
            'CH' => ['Швейцария', 'Швейцарии', 'в Швейцарии', 'Switzerland', 'Schweiz', 'CHF', 'Europe/Zurich', '+41', 'lang' => 'de',
                'reg' => $o('FINMA', 'Управление по надзору за финансовыми рынками', 'https://www.finma.ch'),
                'cb' => $o('НБШ', 'Национальный банк Швейцарии', 'https://www.snb.ch'),
                'dg' => $o('esisuisse', 'Система защиты депозитов Швейцарии', 'https://www.esisuisse.ch', $all(100_000))],
            'GB' => ['Великобритания', 'Великобритании', 'в Великобритании', 'United Kingdom', 'United Kingdom', 'GBP', 'Europe/London', '+44', 'lang' => 'en',
                'reg' => $o('FCA', 'Управление по финансовому регулированию и надзору', 'https://www.fca.org.uk'),
                'cb' => $o('Банк Англии', 'Банк Англии', 'https://www.bankofengland.co.uk'),
                'dg' => $o('FSCS', 'Схема компенсации в сфере финансовых услуг', 'https://www.fscs.org.uk', $all(120_000))],
            'SE' => ['Швеция', 'Швеции', 'в Швеции', 'Sweden', 'Sverige', 'SEK', 'Europe/Stockholm', '+46', 'lang' => 'sv',
                'reg' => $o('FI', 'Финансовая инспекция Швеции', 'https://www.fi.se'),
                'cb' => $o('Риксбанк', 'Банк Швеции', 'https://www.riksbank.se'),
                'dg' => $o('Riksgälden', 'Национальное управление долга Швеции', 'https://www.riksgalden.se')],
            'NO' => ['Норвегия', 'Норвегии', 'в Норвегии', 'Norway', 'Norge', 'NOK', 'Europe/Oslo', '+47', 'lang' => 'no',
                'reg' => $o('Finanstilsynet', 'Управление финансового надзора Норвегии', 'https://www.finanstilsynet.no'),
                'cb' => $o('Norges Bank', 'Банк Норвегии', 'https://www.norges-bank.no'),
                'dg' => $o('Bankenes sikringsfond', 'Гарантийный фонд банков Норвегии', 'https://www.bankenessikringsfond.no', $all(2_000_000))],

            // ── Америка и Океания
            'US' => ['США', 'США', 'в США', 'United States', 'United States', 'USD', 'America/New_York', '+1', 'lang' => 'en', 'cur' => [],
                'reg' => $o('OCC', 'Управление контролёра денежного обращения', 'https://www.occ.gov'),
                'cb' => $o('ФРС', 'Федеральная резервная система', 'https://www.federalreserve.gov'),
                'dg' => $o('FDIC', 'Федеральная корпорация страхования депозитов', 'https://www.fdic.gov', $all(250_000))],
            'CA' => ['Канада', 'Канады', 'в Канаде', 'Canada', 'Canada', 'CAD', 'America/Toronto', '+1', 'lang' => 'en',
                'reg' => $o('OSFI', 'Управление суперинтенданта финансовых учреждений', 'https://www.osfi-bsif.gc.ca'),
                'cb' => $o('Банк Канады', 'Банк Канады', 'https://www.bankofcanada.ca'),
                'dg' => $o('CDIC', 'Канадская корпорация страхования депозитов', 'https://www.cdic.ca', $all(100_000))],
            'BR' => ['Бразилия', 'Бразилии', 'в Бразилии', 'Brazil', 'Brasil', 'BRL', 'America/Sao_Paulo', '+55', 'lang' => 'pt', 'reg' => 'cb',
                'cb' => $o('BCB', 'Центральный банк Бразилии', 'https://www.bcb.gov.br'),
                'dg' => $o('FGC', 'Кредитный гарантийный фонд', 'https://www.fgc.org.br', $all(250_000))],
            'MX' => ['Мексика', 'Мексики', 'в Мексике', 'Mexico', 'México', 'MXN', 'America/Mexico_City', '+52', 'lang' => 'es',
                'reg' => $o('CNBV', 'Национальная банковская комиссия и комиссия по ценным бумагам', 'https://www.gob.mx/cnbv'),
                'cb' => $o('Banxico', 'Банк Мексики', 'https://www.banxico.org.mx'),
                'dg' => $o('IPAB', 'Институт защиты банковских сбережений', 'https://www.gob.mx/ipab')],
            'AU' => ['Австралия', 'Австралии', 'в Австралии', 'Australia', 'Australia', 'AUD', 'Australia/Sydney', '+61', 'lang' => 'en',
                'reg' => $o('APRA', 'Австралийское управление пруденциального регулирования', 'https://www.apra.gov.au'),
                'cb' => $o('RBA', 'Резервный банк Австралии', 'https://www.rba.gov.au'),
                'dg' => $o('FCS', 'Схема финансовых требований', 'https://www.fcs.gov.au', $all(250_000))],
        ];
    }

    /** Все страны справочника: код → значения полей карточки страны (как в CountryResource). */
    public static function all(): array
    {
        static $all;

        return $all ??= collect(self::rows())->map(fn (array $r, string $code) => self::values($code, $r))->sortBy('name', SORT_LOCALE_STRING)->all();
    }

    /** A189 · Языки для подсказок: код ISO 639-1 → название. */
    public const LANGUAGES = [
        'ru' => 'русский', 'kk' => 'казахский', 'uz' => 'узбекский', 'ky' => 'киргизский', 'tg' => 'таджикский', 'tk' => 'туркменский',
        'be' => 'белорусский', 'uk' => 'украинский', 'hy' => 'армянский', 'az' => 'азербайджанский', 'ka' => 'грузинский', 'ro' => 'румынский',
        'mn' => 'монгольский', 'tr' => 'турецкий', 'ar' => 'арабский', 'he' => 'иврит', 'zh' => 'китайский', 'ko' => 'корейский', 'ja' => 'японский',
        'hi' => 'хинди', 'th' => 'тайский', 'vi' => 'вьетнамский', 'id' => 'индонезийский', 'ms' => 'малайский', 'en' => 'английский',
        'de' => 'немецкий', 'fr' => 'французский', 'it' => 'итальянский', 'es' => 'испанский', 'pt' => 'португальский', 'nl' => 'нидерландский',
        'pl' => 'польский', 'cs' => 'чешский', 'sr' => 'сербский', 'el' => 'греческий', 'lt' => 'литовский', 'lv' => 'латышский', 'et' => 'эстонский',
        'fi' => 'финский', 'sv' => 'шведский', 'no' => 'норвежский',
    ];

    /** A189 · Телефонные коды справочника: код → «Страна». */
    public static function phoneCodes(): array
    {
        return collect(self::all())->groupBy('phone_code')->map(fn ($g) => $g->pluck('name')->implode(', '))->sortKeys()->all();
    }

    public static function find(?string $code): ?array
    {
        return $code ? (self::all()[strtoupper($code)] ?? null) : null;
    }

    private static function values(string $code, array $r): array
    {
        $currency = $r[5];
        $cb = $r['cb'] ?? null;
        $reg = ($r['reg'] ?? null) === 'cb' ? $cb : ($r['reg'] ?? null);

        return [
            'name' => $r[0], 'code' => $code, 'slug' => strtolower($code), 'flag' => CurrencyInfo::flag($code),
            'name_genitive' => $r[1], 'name_locative' => $r[2], 'name_en' => $r[3], 'name_native' => $r[4],
            'currency' => $currency, 'currency_symbol' => CurrencyInfo::symbol($currency),
            'currencies' => array_values(array_unique([$currency, 'USD', 'EUR', ...($r['cur'] ?? [])])),
            'timezone' => $r[6], 'phone_code' => $r[7], 'locale' => $r['lang'] ?? 'ru',
            'regulator' => $reg, 'central_bank' => $cb, 'deposit_guarantee' => $r['dg'] ?? null,
        ];
    }
}
