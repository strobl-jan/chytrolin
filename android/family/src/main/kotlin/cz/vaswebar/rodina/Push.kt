package cz.vaswebar.rodina

import android.content.Context
import android.util.Log
import com.google.firebase.FirebaseApp
import com.google.firebase.FirebaseOptions
import com.google.firebase.messaging.FirebaseMessaging
import org.json.JSONObject

/**
 * Upozornění přes Firebase Cloud Messaging.
 * Údaje Firebase projektu (nejsou tajné, jsou v každé aplikaci) posílá server v /api/family_push.php,
 * takže APK nemusí obsahovat google-services.json a projekt jde vyměnit bez nového sestavení.
 */
object Push {
    const val CHANNEL_ID = "zpravy"
    private const val TAG = "RodinaPush"
    private const val PREFS = "push"

    private fun prefs(ctx: Context) = ctx.getSharedPreferences(PREFS, Context.MODE_PRIVATE)

    /** Nastaví Firebase z uložené konfigurace. Vrací false, když ještě žádná není. */
    fun initFromSaved(ctx: Context): Boolean {
        val json = prefs(ctx).getString("config", null) ?: return false
        return try { init(ctx, JSONObject(json)) } catch (e: Exception) { Log.w(TAG, "Uložená konfigurace je neplatná", e); false }
    }

    /** Uloží konfiguraci ze serveru a nastaví Firebase. */
    fun configure(ctx: Context, config: JSONObject): Boolean {
        if (!init(ctx, config)) return false
        prefs(ctx).edit().putString("config", config.toString()).apply()
        return true
    }

    private fun init(ctx: Context, c: JSONObject): Boolean {
        if (FirebaseApp.getApps(ctx).isNotEmpty()) return true
        val appId = c.optString("app_id"); val apiKey = c.optString("api_key")
        val projectId = c.optString("project_id"); val senderId = c.optString("sender_id")
        if (appId.isEmpty() || apiKey.isEmpty() || projectId.isEmpty() || senderId.isEmpty()) return false
        val options = FirebaseOptions.Builder()
            .setApplicationId(appId)
            .setApiKey(apiKey)
            .setProjectId(projectId)
            .setGcmSenderId(senderId)
            .build()
        FirebaseApp.initializeApp(ctx.applicationContext, options)
        return true
    }

    fun isReady(ctx: Context) = FirebaseApp.getApps(ctx).isNotEmpty()

    fun savedToken(ctx: Context): String = prefs(ctx).getString("token", "") ?: ""
    fun saveToken(ctx: Context, token: String) = prefs(ctx).edit().putString("token", token).apply()

    /** Zjistí token zařízení. Výsledek (token nebo chyba) přijde v callbacku na hlavním vlákně. */
    fun fetchToken(ctx: Context, done: (token: String?, error: String?) -> Unit) {
        if (!isReady(ctx)) { done(null, "Upozornění nejsou na serveru nastavená."); return }
        val fm = FirebaseMessaging.getInstance()
        fm.isAutoInitEnabled = true
        fm.token.addOnCompleteListener { task ->
            if (task.isSuccessful && !task.result.isNullOrEmpty()) {
                saveToken(ctx, task.result)
                done(task.result, null)
            } else {
                Log.w(TAG, "Token se nepodařilo získat", task.exception)
                done(null, "Telefon se nepřipojil ke službě upozornění. Má Google Play služby a internet?")
            }
        }
    }

    fun disable(ctx: Context) {
        if (isReady(ctx)) {
            val fm = FirebaseMessaging.getInstance()
            fm.isAutoInitEnabled = false
            fm.deleteToken()
        }
        saveToken(ctx, "")
    }
}
