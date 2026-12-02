export type LegalSection = { title: string; body: string[] };
export type LegalDocument = { eyebrow: string; title: string; lede: string; updated: string; sections: LegalSection[] };
type Locale = "fr" | "en" | "ar";

const CONTACT = "support@jilouljadid.com";
const UPDATED = { fr: "Dernière mise à jour : 2 décembre 2026", en: "Last updated: December 2, 2026", ar: "آخر تحديث: 2 ديسمبر 2026" };

const privacy: Record<Locale, LegalDocument> = {
  fr: {
    eyebrow: "Jiloul Jadid",
    title: "Politique de confidentialité",
    lede: "Comment Jiloul Jadid collecte, utilise et protège vos données personnelles, sur le site et dans l’application mobile.",
    updated: UPDATED.fr,
    sections: [
      {
        title: "Qui sommes-nous",
        body: [
          `Jiloul Jadid (« La Nouvelle Génération ») est une association basée à Médina Baye, Kaolack (Sénégal). Elle est responsable des données traitées sur jilouljadid.com et dans l’application Jiloul Jadid. Contact : ${CONTACT}.`,
        ],
      },
      {
        title: "Données que nous collectons",
        body: [
          "Compte : prénom, nom, adresse e-mail et/ou numéro de téléphone, mot de passe (chiffré, jamais lisible par nous), langue.",
          "Carte de membre : photo, lieu, fonction, pays, date d’adhésion et numéro de membre.",
          "Activité : inscriptions aux événements, demandes d’adhésion, messages dans les discussions, questions posées, progression dans les cours.",
          "Paiements et dons : montant, moyen choisi (Wave, Orange Money, carte) et statut. Les paiements sont traités par nos prestataires (PayTech, Wave, Orange Money, Stripe) : nous ne recevons ni ne conservons vos codes ou numéros de carte.",
          "Technique : jeton de connexion stocké sur votre appareil, abonnement aux notifications si vous l’acceptez, et statistiques de fréquentation anonymes (Plausible, sans cookie publicitaire).",
        ],
      },
      {
        title: "Pourquoi nous les utilisons",
        body: [
          "Gérer votre compte, votre adhésion et votre carte de membre ; traiter vos paiements et dons ; vous envoyer les informations et notifications que vous avez demandées ; assurer la sécurité du service ; respecter nos obligations légales et comptables.",
          "Nous ne vendons pas vos données et ne les utilisons pas pour de la publicité.",
        ],
      },
      {
        title: "Avec qui nous les partageons",
        body: [
          "Uniquement avec les responsables habilités de l’association (bureau, secrétariat, coordination) et avec les prestataires techniques nécessaires : hébergement, envoi d’e-mails et de SMS, prestataires de paiement. Ils n’agissent que sur nos instructions.",
        ],
      },
      {
        title: "Durée de conservation",
        body: [
          "Vos données sont conservées tant que votre compte existe. Quand vous supprimez votre compte, vos données personnelles sont effacées ; seules les traces de paiement sont conservées, sans lien avec votre compte, pour nos obligations comptables.",
        ],
      },
      {
        title: "Vos droits",
        body: [
          "Vous pouvez consulter et compléter vos informations depuis votre espace membre, demander leur correction, ou supprimer votre compte à tout moment (voir ci-dessous).",
          `Pour toute demande : ${CONTACT}. Conformément à la loi sénégalaise n° 2008-12 sur la protection des données personnelles, vous pouvez aussi saisir la Commission de Protection des Données Personnelles (CDP).`,
        ],
      },
      {
        title: "Supprimer votre compte",
        body: [
          "Connectez-vous, ouvrez « Mon espace » puis « Mon profil », et utilisez « Supprimer mon compte ». La suppression est immédiate et définitive.",
          `Si vous n’avez plus accès à votre compte, écrivez à ${CONTACT} depuis l’adresse ou en indiquant le numéro de téléphone du compte.`,
        ],
      },
      {
        title: "Enfants",
        body: [
          "Les comptes des mineurs sont créés et gérés par un parent ou tuteur, avec son consentement.",
        ],
      },
      {
        title: "Modifications",
        body: [
          "Nous pouvons mettre à jour cette politique. La date de dernière mise à jour figure en haut de cette page.",
        ],
      },
    ],
  },
  en: {
    eyebrow: "Jiloul Jadid",
    title: "Privacy policy",
    lede: "How Jiloul Jadid collects, uses and protects your personal data on the website and in the mobile app.",
    updated: UPDATED.en,
    sections: [
      {
        title: "Who we are",
        body: [
          `Jiloul Jadid ("The New Generation") is an association based in Medina Baye, Kaolack (Senegal). It is responsible for the data processed on jilouljadid.com and in the Jiloul Jadid app. Contact: ${CONTACT}.`,
        ],
      },
      {
        title: "Data we collect",
        body: [
          "Account: first name, last name, email address and/or phone number, password (encrypted, never readable by us), language.",
          "Membership card: photo, place, role, country, joining date and member number.",
          "Activity: event registrations, membership requests, discussion messages, questions asked, course progress.",
          "Payments and donations: amount, method (Wave, Orange Money, card) and status. Payments are processed by our providers (PayTech, Wave, Orange Money, Stripe): we never receive or store your PINs or card numbers.",
          "Technical: a sign-in token stored on your device, a notification subscription if you accept it, and anonymous visit statistics (Plausible, no advertising cookies).",
        ],
      },
      {
        title: "Why we use it",
        body: [
          "To manage your account, membership and membership card; process your payments and donations; send you the information and notifications you asked for; keep the service secure; meet our legal and accounting obligations.",
          "We do not sell your data or use it for advertising.",
        ],
      },
      {
        title: "Who we share it with",
        body: [
          "Only with authorised officers of the association (board, secretariat, coordination) and the technical providers we need: hosting, email and SMS delivery, payment providers. They act only on our instructions.",
        ],
      },
      {
        title: "Retention",
        body: [
          "Your data is kept while your account exists. When you delete your account, your personal data is erased; only payment records are kept, unlinked from your account, for accounting purposes.",
        ],
      },
      {
        title: "Your rights",
        body: [
          "You can view and complete your information from your member area, ask for corrections, or delete your account at any time (see below).",
          `For any request: ${CONTACT}. Under Senegalese law no. 2008-12 on personal data protection, you may also contact the Commission de Protection des Données Personnelles (CDP).`,
        ],
      },
      {
        title: "Deleting your account",
        body: [
          "Sign in, open \"My space\" then \"My profile\", and use \"Delete my account\". Deletion is immediate and permanent.",
          `If you can no longer access your account, email ${CONTACT} from the account's address or with the account's phone number.`,
        ],
      },
      {
        title: "Children",
        body: ["Accounts for minors are created and managed by a parent or guardian, with their consent."],
      },
      {
        title: "Changes",
        body: ["We may update this policy. The last update date is shown at the top of this page."],
      },
    ],
  },
  ar: {
    eyebrow: "جيل جديد",
    title: "سياسة الخصوصية",
    lede: "كيف تجمع جمعية جيل جديد بياناتك الشخصية وتستخدمها وتحميها على الموقع وفي تطبيق الهاتف.",
    updated: UPDATED.ar,
    sections: [
      {
        title: "من نحن",
        body: [
          `جيل جديد («الجيل الجديد») جمعية مقرها مدينة باي، كولخ (السنغال)، وهي المسؤولة عن البيانات المعالَجة على jilouljadid.com وفي تطبيق جيل جديد. للتواصل: ${CONTACT}.`,
        ],
      },
      {
        title: "البيانات التي نجمعها",
        body: [
          "الحساب: الاسم واللقب، البريد الإلكتروني و/أو رقم الهاتف، كلمة المرور (مشفّرة ولا يمكننا قراءتها)، اللغة.",
          "بطاقة العضوية: الصورة، المكان، الوظيفة، البلد، تاريخ الانضمام ورقم العضوية.",
          "النشاط: التسجيل في الفعاليات، طلبات الانضمام، رسائل النقاش، الأسئلة، التقدّم في الدروس.",
          "المدفوعات والتبرعات: المبلغ ووسيلة الدفع (Wave، Orange Money، بطاقة) والحالة. تتم المعالجة عبر مزوّدينا (PayTech، Wave، Orange Money، Stripe)، ولا نستلم أو نحفظ رموزك السرية أو أرقام بطاقاتك.",
          "بيانات تقنية: رمز تسجيل الدخول المحفوظ على جهازك، والاشتراك في الإشعارات إن وافقت، وإحصاءات زيارات مجهولة الهوية (Plausible، دون ملفات تعريف إعلانية).",
        ],
      },
      {
        title: "لماذا نستخدمها",
        body: [
          "لإدارة حسابك وعضويتك وبطاقتك، ومعالجة مدفوعاتك وتبرعاتك، وإرسال المعلومات والإشعارات التي طلبتها، وتأمين الخدمة، والوفاء بالتزاماتنا القانونية والمحاسبية.",
          "لا نبيع بياناتك ولا نستخدمها للإعلانات.",
        ],
      },
      {
        title: "مع من نشاركها",
        body: [
          "فقط مع المسؤولين المخوّلين في الجمعية (المكتب، الأمانة، التنسيق) ومع المزوّدين التقنيين الضروريين: الاستضافة، إرسال البريد والرسائل القصيرة، مزوّدي الدفع، وهم يعملون وفق تعليماتنا فقط.",
        ],
      },
      {
        title: "مدة الاحتفاظ",
        body: [
          "نحتفظ ببياناتك ما دام حسابك قائمًا. عند حذف حسابك تُمحى بياناتك الشخصية، ولا يُحتفظ إلا بسجلات الدفع دون ربطها بحسابك لأغراض محاسبية.",
        ],
      },
      {
        title: "حقوقك",
        body: [
          "يمكنك الاطلاع على معلوماتك وإكمالها من فضاء العضو، وطلب تصحيحها، أو حذف حسابك في أي وقت (انظر أدناه).",
          `لأي طلب: ${CONTACT}. ووفقًا للقانون السنغالي رقم 2008-12 لحماية البيانات الشخصية، يمكنك أيضًا مراجعة لجنة حماية البيانات الشخصية (CDP).`,
        ],
      },
      {
        title: "حذف حسابك",
        body: [
          "سجّل الدخول، وافتح «مساحتي» ثم «ملفي الشخصي»، واستخدم «حذف حسابي». الحذف فوري ونهائي.",
          `إذا لم يعد بإمكانك الدخول إلى حسابك، راسلنا على ${CONTACT} من بريد الحساب أو مع ذكر رقم هاتفه.`,
        ],
      },
      {
        title: "الأطفال",
        body: ["يُنشئ حسابات القاصرين ويديرها أحد الوالدين أو الوصي بموافقته."],
      },
      {
        title: "التعديلات",
        body: ["قد نحدّث هذه السياسة، ويظهر تاريخ آخر تحديث أعلى هذه الصفحة."],
      },
    ],
  },
};

const deletion: Record<Locale, LegalDocument> = {
  fr: {
    eyebrow: "Jiloul Jadid",
    title: "Supprimer mon compte",
    lede: "Vous pouvez supprimer votre compte Jiloul Jadid à tout moment, depuis le site ou l’application.",
    updated: UPDATED.fr,
    sections: [
      {
        title: "Depuis le site ou l’application",
        body: [
          "1. Connectez-vous à votre compte.",
          "2. Ouvrez « Mon espace », puis la section « Mon profil ».",
          "3. En bas de la page, choisissez « Supprimer mon compte », saisissez votre mot de passe et confirmez.",
        ],
      },
      {
        title: "Ce qui est supprimé",
        body: [
          "Votre compte, votre profil et votre photo, votre carte de membre, vos adhésions, vos inscriptions, vos messages et vos notifications sont supprimés immédiatement et définitivement.",
          "Les traces des paiements déjà effectués sont conservées, sans lien avec votre compte, pour nos obligations comptables.",
        ],
      },
      {
        title: "Vous n’avez plus accès à votre compte ?",
        body: [
          `Écrivez à ${CONTACT} en indiquant l’adresse e-mail ou le numéro de téléphone du compte. Nous traitons la demande sous 30 jours.`,
        ],
      },
    ],
  },
  en: {
    eyebrow: "Jiloul Jadid",
    title: "Delete my account",
    lede: "You can delete your Jiloul Jadid account at any time, from the website or the app.",
    updated: UPDATED.en,
    sections: [
      {
        title: "From the website or the app",
        body: [
          "1. Sign in to your account.",
          "2. Open \"My space\", then the \"My profile\" section.",
          "3. At the bottom of the page, choose \"Delete my account\", enter your password and confirm.",
        ],
      },
      {
        title: "What is deleted",
        body: [
          "Your account, profile and photo, membership card, memberships, registrations, messages and notifications are deleted immediately and permanently.",
          "Records of payments already made are kept, unlinked from your account, for accounting purposes.",
        ],
      },
      {
        title: "Can't access your account?",
        body: [`Email ${CONTACT} with the account's email address or phone number. We handle requests within 30 days.`],
      },
    ],
  },
  ar: {
    eyebrow: "جيل جديد",
    title: "حذف حسابي",
    lede: "يمكنك حذف حسابك في جيل جديد في أي وقت، من الموقع أو من التطبيق.",
    updated: UPDATED.ar,
    sections: [
      {
        title: "من الموقع أو التطبيق",
        body: [
          "1. سجّل الدخول إلى حسابك.",
          "2. افتح «مساحتي» ثم قسم «ملفي الشخصي».",
          "3. في أسفل الصفحة اختر «حذف حسابي»، وأدخل كلمة المرور ثم أكّد.",
        ],
      },
      {
        title: "ما الذي يُحذف",
        body: [
          "يُحذف حسابك وملفك الشخصي وصورتك وبطاقة العضوية والعضويات والتسجيلات والرسائل والإشعارات فورًا وبشكل نهائي.",
          "تُحفظ سجلات المدفوعات السابقة دون ربطها بحسابك لأغراض محاسبية.",
        ],
      },
      {
        title: "لا يمكنك الدخول إلى حسابك؟",
        body: [`راسلنا على ${CONTACT} مع ذكر البريد الإلكتروني أو رقم الهاتف المرتبط بالحساب، ونعالج الطلب خلال 30 يومًا.`],
      },
    ],
  },
};

function pick(docs: Record<Locale, LegalDocument>, locale: string): LegalDocument {
  return docs[(locale in docs ? locale : "fr") as Locale];
}

export const privacyPolicy = (locale: string) => pick(privacy, locale);
export const accountDeletion = (locale: string) => pick(deletion, locale);
