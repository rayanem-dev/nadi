<?php
/** Aide publique : source unique de la page « Aide » et de naim-kb.json. [id, audience, [fr…], [en…], [ar…]] */
const AIDE = [
['connexion', 'utilisateur',
 ['Comment se connecter ?', 'Saisissez le code du club, votre identifiant et votre mot de passe, puis validez. Le code du club vous est donné à l’ouverture de votre espace.'],
 ['How do I sign in?', 'Enter the club code, your username and your password, then confirm. The club code is given to you when your space is opened.'],
 ['كيف أسجّل الدخول؟', 'أدخل رمز النادي واسم المستخدم وكلمة السر ثم أكّد. يُمنح لك رمز النادي عند فتح فضائك.']],
['adherent-ajouter', 'utilisateur',
 ['Comment ajouter un adhérent ?', 'Ouvrez « Adhérents », puis « Nouvel adhérent ». Saisissez le nom, le prénom et le sexe, puis enregistrez. La carte QR est créée en même temps.'],
 ['How do I add a member?', 'Open “Members”, then “New member”. Enter last name, first name and gender, then save. The QR card is created at the same time.'],
 ['كيف أضيف منخرطا؟', 'افتح «المنخرطون» ثم «منخرط جديد». أدخل اللقب والاسم والجنس ثم احفظ. تُنشأ بطاقة QR في نفس الوقت.']],
['abonner', 'utilisateur',
 ['Comment abonner ou renouveler ?', 'Sur la fiche de l’adhérent, choisissez la formule puis « Abonner ou renouveler ». Sans date de début, le nouvel abonnement commence à la suite de celui en cours.'],
 ['How do I subscribe or renew?', 'On the member page, pick a plan then “Subscribe or renew”. Without a start date, the new subscription follows the current one.'],
 ['كيف أشترك أو أجدّد؟', 'في صفحة المنخرط اختر الصيغة ثم «اشتراك أو تجديد». بدون تاريخ بداية يبدأ الاشتراك الجديد بعد الاشتراك الجاري.']],
['encaisser', 'utilisateur',
 ['Comment encaisser un paiement ?', 'Sur l’abonnement, saisissez le montant et le mode de paiement, puis « Encaisser ». Un paiement partiel est possible et un reçu numéroté est créé à chaque fois.'],
 ['How do I take a payment?', 'On the subscription, enter the amount and method, then “Take payment”. Partial payments are allowed and a numbered receipt is created each time.'],
 ['كيف أحصّل دفعة؟', 'في الاشتراك أدخل المبلغ وطريقة الدفع ثم «تحصيل». الدفع الجزئي ممكن ويُنشأ وصل مرقّم في كل مرة.']],
['gel', 'utilisateur',
 ['Comment geler un abonnement ?', 'Sur l’abonnement, ouvrez « Geler », indiquez les dates et le motif. La fin est repoussée de la durée gelée. « Reprendre » rend les jours non utilisés.'],
 ['How do I freeze a subscription?', 'On the subscription, open “Freeze”, give the dates and the reason. The end date moves by the frozen period. “Resume” gives back unused days.'],
 ['كيف أجمّد اشتراكا؟', 'في الاشتراك افتح «تجميد» وحدد التواريخ والسبب. يتأخر تاريخ النهاية بمدة التجميد، و«استئناف» يعيد الأيام غير المستعملة.']],
['entree', 'utilisateur',
 ['Comment contrôler une entrée ?', 'Ouvrez « Entrée », puis scannez la carte avec la caméra ou un lecteur. Vert autorise, orange avertit, rouge refuse. L’accueil peut laisser entrer avec un motif.'],
 ['How do I check someone in?', 'Open “Check-in” and scan the card with the camera or a reader. Green grants, orange warns, red refuses. The front desk can still let in with a reason.'],
 ['كيف أتحقق من الدخول؟', 'افتح «الدخول» وامسح البطاقة بالكاميرا أو بقارئ. الأخضر يسمح والبرتقالي ينبّه والأحمر يرفض. يمكن للاستقبال السماح مع ذكر السبب.']],
['annuler-recu', 'responsable',
 ['Comment annuler un reçu ?', 'Ouvrez le reçu puis « Annuler le reçu » et indiquez le motif. Le reçu reste visible avec son numéro, qui n’est jamais réutilisé. Réservé au gérant.'],
 ['How do I cancel a receipt?', 'Open the receipt, then “Cancel receipt” and give a reason. The receipt stays visible with its number, which is never reused. Managers only.'],
 ['كيف ألغي وصلا؟', 'افتح الوصل ثم «إلغاء الوصل» واذكر السبب. يبقى الوصل ظاهرا برقمه الذي لا يُعاد استعماله أبدا. للمسيّر فقط.']],
['reserver', 'utilisateur',
 ['Comment réserver un cours ?', 'Sur la page personnelle de l’adhérent, choisissez un cours des sept prochains jours puis « Réserver ». Si le cours est complet, vous passez en liste d’attente.'],
 ['How do I book a class?', 'On the member’s personal page, pick a class in the next seven days and “Book”. If the class is full you join the waiting list.'],
 ['كيف أحجز درسا؟', 'في الصفحة الشخصية للمنخرط اختر درسا خلال الأيام السبعة القادمة ثم «حجز». إذا كان الدرس مكتملا تُسجّل في قائمة الانتظار.']],
['appel', 'utilisateur',
 ['Comment faire l’appel d’un cours ?', 'Ouvrez « Cours », touchez la séance, cochez les personnes présentes puis « Valider l’appel ». La séance est alors comptée pour le coach.'],
 ['How do I take class attendance?', 'Open “Classes”, tap the session, tick who is present then “Save attendance”. The session then counts for the coach.'],
 ['كيف أسجّل الحضور في درس؟', 'افتح «الحصص» واختر الحصة وحدد الحاضرين ثم «تأكيد الحضور». تُحتسب الحصة حينئذ للمدرب.']],
['commissions', 'responsable',
 ['Comment suivre les commissions des coachs ?', 'Créez le coach avec sa commission par séance. Chaque appel validé compte une séance. Dans « Cours », partie « Commissions », marquez le montant du mois comme versé.'],
 ['How do I track coach fees?', 'Create the coach with a fee per session. Each saved attendance counts one session. Under “Classes”, “Fees”, mark the month’s amount as paid.'],
 ['كيف أتابع أجور المدربين؟', 'أنشئ المدرب مع أجر الحصة. كل حضور مؤكد يُحتسب حصة. في «الحصص» قسم «أجور المدربين» سجّل مبلغ الشهر كمدفوع.']],
['rappels', 'utilisateur',
 ['Comment relancer les adhérents ?', 'Ouvrez « Rappels » : fins d’abonnement, séances presque épuisées et restes à payer. Envoyez le message par WhatsApp ou SMS puis touchez « Fait ».'],
 ['How do I send reminders?', 'Open “Reminders”: subscriptions ending, few sessions left and balances due. Send the message by WhatsApp or SMS, then tap “Done”.'],
 ['كيف أذكّر المنخرطين؟', 'افتح «التذكيرات»: اشتراكات تنتهي وحصص على وشك النفاد ومبالغ غير مسددة. أرسل الرسالة عبر واتساب أو رسالة قصيرة ثم اضغط «تم».']],
['statistiques', 'responsable',
 ['Comment voir les statistiques et exporter ?', 'Ouvrez « Statistiques » pour l’affluence par heure, les renouvellements et les recettes sur 30 ou 90 jours. Vous pouvez exporter les adhérents et les reçus.'],
 ['How do I see statistics and export?', 'Open “Statistics” for check-ins by hour, renewals and takings over 30 or 90 days. You can export members and receipts.'],
 ['كيف أطّلع على الإحصائيات وأصدّر البيانات؟', 'افتح «الإحصائيات» لمعرفة الإقبال حسب الساعة والتجديدات والمداخيل خلال 30 أو 90 يوما. يمكنك تصدير المنخرطين والوصولات.']],
['cours-creer', 'responsable',
 ['Comment créer un cours ?', 'Dans « Cours », ouvrez « Nouveau cours » et indiquez le coach, la salle, le jour, l’heure, la durée et les places. Un coach ou une salle déjà pris à cette heure est refusé.'],
 ['How do I create a class?', 'In “Classes”, open “New class” and give the coach, room, day, time, duration and places. A coach or room already taken at that time is refused.'],
 ['كيف أنشئ درسا؟', 'في «الحصص» افتح «درس جديد» وحدد المدرب والقاعة واليوم والساعة والمدة والأماكن. يُرفض المدرب أو القاعة المحجوزان في نفس التوقيت.']],
['creneaux', 'responsable',
 ['Comment séparer les créneaux hommes et femmes ?', 'Dans « Réglages », ajoutez des créneaux avec le jour, les heures et le public. Dès qu’un créneau existe, l’entrée est refusée en dehors des créneaux de la personne.'],
 ['How do I set men’s and women’s hours?', 'In “Settings”, add time slots with the day, hours and audience. Once a slot exists, entry is refused outside the person’s slots.'],
 ['كيف أحدد أوقات الرجال والنساء؟', 'في «الإعدادات» أضف توقيتا باليوم والساعات والفئة. عند وجود توقيت يُرفض الدخول خارج أوقات الشخص.']],
['sauvegardes', 'responsable',
 ['Comment sauvegarder et restaurer mes données ?', 'Dans « Réglages », partie « Sauvegardes », créez une sauvegarde ou téléchargez-la. Pour restaurer, retapez le nom du club ; une sauvegarde de sécurité est faite juste avant.'],
 ['How do I back up and restore my data?', 'In “Settings”, under “Backups”, create a backup or download it. To restore, retype the club name; a safety backup is made just before.'],
 ['كيف أحفظ بياناتي وأسترجعها؟', 'في «الإعدادات» قسم «النسخ الاحتياطية» أنشئ نسخة أو حمّلها. للاسترجاع أعد كتابة اسم النادي، وتُنشأ نسخة أمان قبل ذلك.']],
];

function naim_kb(string $version): array
{
    $p = [];
    foreach (AIDE as [$id, $audience, $fr, $en, $ar]) {
        foreach (['fr' => $fr, 'en' => $en, 'ar' => $ar] as $langue => [$titre, $texte]) {
            $p[] = ['id' => $id, 'langue' => $langue, 'titre' => $titre, 'texte' => $texte, 'url' => "index.php?p=aide#$id", 'audience' => $audience];
        }
    }
    return ['schema' => 1, 'appli' => 'nadi', 'version' => $version, 'passages' => $p];
}
