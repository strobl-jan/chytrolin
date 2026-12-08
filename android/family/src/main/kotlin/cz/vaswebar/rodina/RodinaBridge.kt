package cz.vaswebar.rodina

import android.net.Uri
import android.webkit.JavascriptInterface
import org.json.JSONObject

/**
 * Most mezi webem /rodina/ a telefonem: window.RodinaAndroid.
 * Web si sám drží přihlášení a posílá token na server; tady se jen zjišťuje token a povolení.
 * Odpovědi na asynchronní volání přijdou do window.rodinaNativePush({ok, token, error}).
 */
class RodinaBridge(private val activity: MainActivity) {

    /** Volat smí jen vlastní stránka (kdyby se v okně někdy ocitlo něco cizího). */
    private fun allowed() = activity.isOwnUrl(activity.currentUrl?.let(Uri::parse))

    @JavascriptInterface
    fun version(): String = BuildConfig.VERSION_NAME

    /** {ready: Firebase nastaven, allowed: upozornění povolena v telefonu, token: uložený token} */
    @JavascriptInterface
    fun pushState(): String {
        if (!allowed()) return "{}"
        return JSONObject()
            .put("ready", Push.isReady(activity))
            .put("allowed", activity.notificationsAllowed())
            .put("token", Push.savedToken(activity))
            .toString()
    }

    /** Zapnout upozornění: config = údaje Firebase projektu ze serveru. */
    @JavascriptInterface
    fun enablePush(config: String) {
        if (!allowed()) return
        val cfg = try { JSONObject(config) } catch (_: Exception) { reply(null, "Neplatné nastavení ze serveru."); return }
        activity.runOnUiThread {
            if (!Push.configure(activity, cfg)) { reply(null, "Upozornění nejsou na serveru nastavená."); return@runOnUiThread }
            activity.askNotificationPermission {
                if (!activity.notificationsAllowed()) { reply(null, "denied"); return@askNotificationPermission }
                Push.fetchToken(activity) { token, error -> reply(token, error) }
            }
        }
    }

    @JavascriptInterface
    fun disablePush() {
        if (!allowed()) return
        activity.runOnUiThread { Push.disable(activity) }
    }

    @JavascriptInterface
    fun openNotificationSettings() {
        if (allowed()) activity.openNotificationSettings()
    }

    private fun reply(token: String?, error: String?) {
        val r = JSONObject().put("ok", token != null).put("token", token ?: "").put("error", error ?: "")
        activity.evalJs("window.rodinaNativePush && window.rodinaNativePush($r)")
    }
}
