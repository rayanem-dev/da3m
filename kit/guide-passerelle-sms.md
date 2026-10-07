# Siraj — Guide d'installation du téléphone passerelle SMS (Android)

> Les noms exacts des menus peuvent varier selon la version de l'application et d'Android. Faites toujours le **SMS de test** (étape 7) avant de compter dessus.

## Ce qu'il faut
- **Un téléphone Android** (Android 7 ou plus récent), de préférence **dédié** à l'école et laissé branché au chargeur.
- **Une carte SIM avec un forfait SMS** (idéalement SMS illimités ou un gros paquet : un rappel par famille et par séance consomme vite).
- **Internet en continu** sur ce téléphone (Wi-Fi de l'école ou données mobiles).
- Un compte directeur sur Siraj.

## Application à installer
**« SMS Gateway for Android »** (application libre, dépôt « android-sms-gateway » sur GitHub).
1. Ouvrez le **Play Store**, cherchez « SMS Gateway for Android » et installez-la. Si elle n'apparaît pas, téléchargez l'APK depuis la page « Releases » du projet sur GitHub (autorisez l'installation d'applications inconnues pour ce navigateur, une seule fois).
2. Ouvrez l'application et **autorisez** : envoi de SMS, notifications.
3. Sur Android 13 et plus, si l'application vient d'un APK et que l'envoi de SMS est grisé : *Paramètres → Applications → SMS Gateway → ⋮ → Autoriser les paramètres restreints*, puis redonnez l'autorisation SMS.
4. **Batterie** : *Paramètres → Applications → SMS Gateway → Batterie → Sans restriction* (sinon Android l'endort et les SMS ne partent plus). Sur Xiaomi, Huawei, Oppo, Samsung : activez aussi « démarrage automatique » et verrouillez l'application dans les applications récentes.
5. Dans l'application, activez le **mode « Cloud server »** (serveur cloud) puis appuyez sur **Start / En ligne**. L'application affiche trois informations : **l'adresse du serveur cloud**, un **identifiant** et un **mot de passe**. Notez-les (ou ouvrez l'écran des réglages pour les relire).
   - Le mode « Local server » (adresse du type 192.168…) **ne marche pas avec Siraj** : le serveur Siraj est sur Internet et ne peut pas joindre le réseau de l'école.

## Dans Siraj (directeur)
6. **Réglages → Notifications → SMS automatiques** :
   - *Adresse de la passerelle* : l'adresse https affichée par l'application (exemple : `https://api.sms-gate.app/3rdparty/v1/message`) ;
   - *Identifiant* et *Mot de passe* : ceux de l'application ;
   - *Maximum de SMS par tranche de 6 heures* : 40 par défaut ;
   - cochez **Activer**, cochez les **messages à envoyer par SMS**, puis **Enregistrer**.
7. Ajoutez d'abord **votre téléphone dans votre profil**, puis touchez **« Envoyer un SMS de test »** : vous devez recevoir le SMS dans les secondes qui suivent.
8. Chaque personne choisit ensuite **SMS** dans *Profil → Mes canaux de notification*.

## En cas de problème
| Symptôme | Cause probable |
|---|---|
| « Envoi SMS refusé par la passerelle » | Identifiant ou mot de passe faux, application arrêtée, téléphone sans Internet ou éteint |
| SMS de test reçu, mais pas les rappels | Type non coché dans « Messages envoyés par SMS », notification désactivée dans la liste du dessus, ou la personne n'a pas choisi le canal SMS ni de téléphone dans son profil |
| Rien ne part la nuit | Android a endormi l'application : revoir l'étape 4 |
| Certains SMS n'arrivent pas | Limite ou blocage de l'opérateur : baissez le maximum par tranche de 6 heures |
| « Plafond atteint » | Le maximum de SMS par tranche de 6 heures est atteint : il se libère à la tranche suivante |

## Confidentialité et sécurité — à lire
- En mode cloud, les messages (texte et numéros) **transitent par le serveur cloud de l'application de passerelle** avant d'arriver au téléphone. Si ce n'est pas acceptable pour votre école, ne cochez pas « Invitation » (elle contient un mot de passe provisoire) et limitez les SMS aux rappels de séance.
- Utilisez un **mot de passe de passerelle propre à l'école**, changez-le si un employé quitte l'école.
- Le mot de passe de la passerelle est enregistré dans le classeur de l'école (réglages) et n'est jamais affiché dans Siraj.
- Un seul téléphone par école. Si vous changez de téléphone, mettez à jour l'adresse / l'identifiant / le mot de passe dans Siraj.

---

# العربية — دليل تثبيت هاتف بوابة الرسائل النصية (أندرويد)

**المطلوب:** هاتف أندرويد مخصّص للمدرسة (يُفضَّل أن يبقى موصولاً بالشاحن)، شريحة بباقة رسائل، واتصال دائم بالإنترنت.

1. ثبّتوا تطبيق **«SMS Gateway for Android»** من Play Store (أو ملف APK من صفحة المشروع على GitHub).
2. امنحوه أذونات **إرسال الرسائل** و**الإشعارات**. على أندرويد 13 فما فوق وإن كان مثبَّتاً من APK: «السماح بالإعدادات المقيّدة» من معلومات التطبيق.
3. **البطارية:** اجعلوا التطبيق «بلا قيود»، وفعّلوا التشغيل التلقائي على هواتف شاومي/هواوي/أوبو.
4. فعّلوا وضع **«Cloud server»** واضغطوا **Start**: سيعرض **العنوان** و**المعرّف** و**كلمة السر**. (وضع «Local server» لا يعمل مع سراج.)
5. في سراج: **الإعدادات ← الإشعارات ← رسائل نصية تلقائية**: الصقوا العنوان والمعرّف وكلمة السر، فعّلوا الميزة، وحدّدوا الرسائل المرسلة بالنص، ثم احفظوا.
6. أضيفوا هاتفكم في ملفكم واضغطوا **«إرسال رسالة نصية تجريبية»**.
7. يختار كل شخص **SMS** من **الملف ← قنوات الإشعار الخاصة بي**.

**تنبيه خصوصية:** في الوضع السحابي تمرّ الرسائل (النص والأرقام) عبر الخادم السحابي للتطبيق. إن لم يكن ذلك مقبولاً فلا تحدّدوا «الدعوة» (تحتوي كلمة سر مؤقتة).

---

# English — Android SMS gateway phone setup

**You need:** a dedicated Android phone (kept on charge), a SIM with an SMS plan, and a constant Internet connection.

1. Install **“SMS Gateway for Android”** from the Play Store (or the APK from the project's GitHub releases).
2. Grant **SMS** and **notification** permissions. On Android 13+ with an APK install: “Allow restricted settings” in the app info.
3. **Battery:** set the app to “Unrestricted”; enable auto-start on Xiaomi / Huawei / Oppo.
4. Turn on **“Cloud server”** mode and press **Start**: it shows the **address**, a **username** and a **password**. (“Local server” mode does not work with Siraj.)
5. In Siraj: **Settings → Notifications → Automatic SMS**: paste the address, username and password, enable it, tick the messages to send by SMS, then Save.
6. Add your phone to your profile and tap **“Send a test SMS”**.
7. Each person picks **SMS** in **Profile → My notification channels**.

**Privacy note:** in cloud mode, messages (text and numbers) pass through the gateway app's cloud server. If that is not acceptable, do not tick “Invitation” (it contains a temporary password).
