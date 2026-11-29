package cz.vaswebar.chytrolin

import android.speech.tts.TextToSpeech
import android.speech.tts.UtteranceProgressListener
import android.util.Log
import android.webkit.JavascriptInterface
import org.json.JSONObject
import java.util.Locale

/**
 * Minimální most mezi webem a Androidem (window.ChytrolinBridge).
 * Volá se jen z vlastní domény – WebView jinou stránku nenačte a každá metoda to ještě ověří.
 */
class JsBridge(private val activity: MainActivity) {

    private var tts: TextToSpeech? = null
    @Volatile private var ttsReady = false
    @Volatile private var speaking = false

    init {
        tts = TextToSpeech(activity) { status ->
            if (status == TextToSpeech.SUCCESS) {
                val result = tts?.setLanguage(Locale.forLanguageTag("cs-CZ"))
                ttsReady = result != TextToSpeech.LANG_MISSING_DATA && result != TextToSpeech.LANG_NOT_SUPPORTED
                if (!ttsReady) Log.w(MainActivity.TAG, "Čeština v TTS chybí – nainstalujte český hlas (viz TABLET_SETUP.md)")
                tts?.setSpeechRate(0.95f)
                tts?.setOnUtteranceProgressListener(object : UtteranceProgressListener() {
                    override fun onStart(id: String?) { speaking = true }
                    override fun onDone(id: String?) { finished() }
                    @Deprecated("API < 21") override fun onError(id: String?) { finished() }
                    override fun onError(id: String?, errorCode: Int) { finished() }
                })
            } else {
                Log.w(MainActivity.TAG, "TTS se nepodařilo spustit ($status)")
            }
        }
    }

    private fun finished() {
        speaking = false
        activity.evalJs("window.chytrolinTtsDone && window.chytrolinTtsDone()")
    }

    private fun own(): Boolean {
        var ok = false
        val latch = java.util.concurrent.CountDownLatch(1)
        activity.runOnUiThread { ok = activity.currentPageIsOwn(); latch.countDown() }
        latch.await(2, java.util.concurrent.TimeUnit.SECONDS)
        return ok
    }

    @JavascriptInterface
    fun getStatus(): String {
        if (!own()) return "{}"
        val (battery, charging) = activity.batteryStatus()
        return JSONObject()
            .put("apkVersionCode", BuildConfig.VERSION_CODE)
            .put("apkVersionName", BuildConfig.VERSION_NAME)
            .put("battery", battery ?: JSONObject.NULL)
            .put("charging", charging ?: JSONObject.NULL)
            .put("deviceOwner", activity.isDeviceOwner())
            .put("ttsReady", ttsReady)
            .toString()
    }

    /** Přečte text česky. Po dočtení web dostane window.chytrolinTtsDone(). Vrací false, když TTS nejde. */
    @JavascriptInterface
    fun speak(text: String): Boolean {
        if (!own() || !ttsReady) return false
        val clean = text.take(4000)
        speaking = true
        tts?.speak(clean, TextToSpeech.QUEUE_FLUSH, null, "u" + System.nanoTime())
        return true
    }

    @JavascriptInterface
    fun stopSpeaking() {
        if (!own()) return
        tts?.stop()
        speaking = false
    }

    @JavascriptInterface
    fun isSpeaking(): Boolean = speaking

    @JavascriptInterface
    fun isTtsReady(): Boolean = ttsReady

    @JavascriptInterface
    fun checkForUpdate() {
        if (!own()) return
        Updater.checkNow(activity)
    }

    @JavascriptInterface
    fun exitKiosk() {
        if (!own()) return
        activity.exitKiosk()
    }

    /** Jas 0–1, záporná hodnota = podle systému (noční režim webu). */
    @JavascriptInterface
    fun setBrightness(value: Double) {
        if (!own()) return
        activity.setScreenBrightness(value.toFloat())
    }

    fun shutdown() {
        tts?.shutdown()
        tts = null
    }
}
