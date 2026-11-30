'use strict';
(() => {
  // Labels are also used before the site's language dictionaries are loaded.
  const labels={
    ru:['Вход на сайт','Подтвердите, что вы человек, чтобы продолжить.','Я не робот','Идёт проверка…','Проверка пройдена','Проверка не удалась. Попробуйте ещё раз.','Сначала пройдите проверку.','Слишком много попыток. Попробуйте позже.'],
    en:['Enter the site','Confirm you are human to continue.','I’m not a robot','Verifying…','Verified','Verification failed. Please try again.','Complete the check first.','Too many attempts. Try again later.'],
    de:['Website öffnen','Bestätigen Sie bitte, dass Sie ein Mensch sind.','Ich bin kein Roboter','Überprüfung läuft…','Bestätigt','Prüfung fehlgeschlagen. Bitte erneut versuchen.','Bitte zuerst die Prüfung abschließen.','Zu viele Versuche. Versuchen Sie es später.'],
    fr:['Accéder au site','Confirmez que vous êtes une personne pour continuer.','Je ne suis pas un robot','Vérification…','Vérification réussie','Échec de la vérification. Réessayez.','Effectuez d’abord la vérification.','Trop de tentatives. Réessayez plus tard.'],
    es:['Entrar al sitio','Confirma que eres una persona para continuar.','No soy un robot','Verificando…','Verificación completada','La verificación falló. Inténtalo de nuevo.','Primero completa la verificación.','Demasiados intentos. Inténtalo más tarde.'],
    it:['Accedi al sito','Conferma di essere una persona per continuare.','Non sono un robot','Verifica in corso…','Verifica completata','Verifica non riuscita. Riprova.','Completa prima la verifica.','Troppi tentativi. Riprova più tardi.'],
    pt:['Entrar no site','Confirme que você é uma pessoa para continuar.','Não sou um robô','Verificando…','Verificação concluída','A verificação falhou. Tente novamente.','Conclua a verificação primeiro.','Muitas tentativas. Tente mais tarde.'],
    tr:['Siteye giriş','Devam etmek için insan olduğunuzu doğrulayın.','Ben robot değilim','Doğrulanıyor…','Doğrulandı','Doğrulama başarısız. Tekrar deneyin.','Önce doğrulamayı tamamlayın.','Çok fazla deneme. Daha sonra tekrar deneyin.'],
    ar:['الدخول إلى الموقع','أكّد أنك إنسان للمتابعة.','أنا لست روبوتًا','جارٍ التحقق…','تم التحقق','تعذر التحقق. حاول مجددًا.','أكمل التحقق أولًا.','محاولات كثيرة. حاول لاحقًا.'],
    zh:['进入网站','请完成人机验证以继续。','我不是机器人','正在验证…','验证通过','验证失败，请重试。','请先完成验证。','尝试次数过多，请稍后再试。'],
    ja:['サイトに入る','続行するには人間であることを確認してください。','私はロボットではありません','確認中…','確認が完了しました','確認できませんでした。もう一度お試しください。','先に確認を完了してください。','試行回数が多すぎます。後ほどお試しください。'],
    ko:['사이트 입장','계속하려면 사람인지 확인해 주세요.','로봇이 아닙니다','확인 중…','확인 완료','확인하지 못했습니다. 다시 시도하세요.','먼저 확인을 완료하세요.','시도가 너무 많습니다. 나중에 다시 시도하세요.'],
    hi:['साइट खोलें','जारी रखने के लिए पुष्टि करें कि आप इंसान हैं।','मैं रोबोट नहीं हूँ','जाँच जारी है…','जाँच पूरी हुई','जाँच विफल रही। फिर कोशिश करें।','पहले जाँच पूरी करें।','बहुत अधिक प्रयास हुए। बाद में कोशिश करें।'],
    bn:['সাইটে প্রবেশ','এগোতে নিশ্চিত করুন যে আপনি মানুষ।','আমি রোবট নই','যাচাই চলছে…','যাচাই সম্পন্ন','যাচাই করা যায়নি। আবার চেষ্টা করুন।','প্রথমে যাচাই সম্পন্ন করুন।','অনেকবার চেষ্টা করা হয়েছে। পরে আবার চেষ্টা করুন।'],
    ur:['سائٹ میں داخل ہوں','جاری رکھنے کے لیے تصدیق کریں کہ آپ انسان ہیں۔','میں روبوٹ نہیں ہوں','تصدیق جاری ہے…','تصدیق ہو گئی','تصدیق نہیں ہوئی۔ دوبارہ کوشش کریں۔','پہلے تصدیق مکمل کریں۔','بہت زیادہ کوششیں ہوئیں۔ بعد میں کوشش کریں۔'],
    id:['Masuk ke situs','Konfirmasikan bahwa Anda manusia untuk melanjutkan.','Saya bukan robot','Memverifikasi…','Terverifikasi','Verifikasi gagal. Coba lagi.','Selesaikan verifikasi dahulu.','Terlalu banyak percobaan. Coba lagi nanti.'],
    vi:['Vào trang web','Xác nhận bạn là người để tiếp tục.','Tôi không phải là rô-bốt','Đang xác minh…','Đã xác minh','Xác minh thất bại. Vui lòng thử lại.','Hãy hoàn tất xác minh trước.','Quá nhiều lần thử. Vui lòng thử lại sau.'],
    fa:['ورود به سایت','برای ادامه تأیید کنید که انسان هستید.','من ربات نیستم','در حال بررسی…','تأیید شد','تأیید نشد. دوباره تلاش کنید.','ابتدا تأیید را انجام دهید.','تلاش‌های زیادی انجام شده است. بعداً تلاش کنید.'],
    uk:['Вхід на сайт','Підтвердьте, що ви людина, щоб продовжити.','Я не робот','Триває перевірка…','Перевірку пройдено','Не вдалося пройти перевірку. Спробуйте ще раз.','Спершу пройдіть перевірку.','Забагато спроб. Спробуйте пізніше.']
  };
  function strings(lang){return labels[lang]||labels.ru;}
  function work(challenge){
    return new Promise((resolve,reject)=>{
      const worker=new Worker('/captcha-worker.js?v=1');
      const timer=setTimeout(()=>finish(null),90000);
      function finish(proof){
        clearTimeout(timer);worker.terminate();
        if(proof)resolve(proof);else reject(Error('captcha'));
      }
      worker.onmessage=e=>finish(e.data);
      worker.onerror=()=>finish(null);
      worker.postMessage(challenge);
    });
  }
  function mount(root,{lang,purpose,request,onVerified}){
    const words=strings(lang),check=document.createElement('button'),mark=document.createElement('span');
    const caption=document.createElement('span'),status=document.createElement('p');
    root.classList.add('human-check');
    check.type='button';check.className='human-button';check.setAttribute('role','checkbox');
    mark.className='human-mark';mark.setAttribute('aria-hidden','true');
    caption.textContent=words[2];check.append(mark,caption);
    status.className='human-status';status.setAttribute('role','status');
    root.replaceChildren(check,status);
    let pass=null,timer,busy=false;
    function reset(text=''){
      pass=null;clearTimeout(timer);check.disabled=false;
      check.setAttribute('aria-checked','false');mark.textContent='';status.textContent=text;
    }
    reset();
    check.onclick=async()=>{
      if(busy||pass)return;
      busy=true;check.disabled=true;status.textContent=words[3];
      try{
        const challenge=await request('captcha',{purpose});
        const captcha=await work(challenge);
        if(!root.isConnected)return;
        const result=await request('captcha-confirm',{purpose,captcha});
        if(!root.isConnected)return;
        if(purpose==='entry'?!result.entered:!result.pass)throw Error('captcha');
        pass=result.pass||true;check.setAttribute('aria-checked','true');mark.textContent='✓';status.textContent=words[4];
        if(result.expiresIn)timer=setTimeout(()=>reset(words[6]),result.expiresIn*1000);
        if(onVerified)await onVerified();
      }catch(e){if(root.isConnected)reset(e.message==='limit'?words[7]:words[5]);}
      finally{busy=false;}
    };
    return {focus:()=>check.focus(),take(){
      if(!pass){status.textContent=words[6];check.focus();throw Error('captcha-required');}
      const token=pass;reset();return token;
    }};
  }
  window.ShishkaCaptcha={mount,strings};
})();
