package cz.vaswebar.chytrolin

import android.app.PendingIntent
import android.content.Context
import android.content.Intent
import android.content.pm.PackageInstaller
import android.net.Uri
import android.os.Build
import android.os.Handler
import android.os.Looper
import android.util.Log
import org.json.JSONObject
import java.io.File
import java.net.HttpURLConnection
import java.net.URL
import java.security.MessageDigest
import java.util.concurrent.atomic.AtomicBoolean

/**
 * Aktualizace APK: {BASE_URL}/apk/latest.json = {versionCode, versionName, url, sha256, size}.
 * Kontrola po startu, pak každých 6 h a na pokyn z adminu (heartbeat → checkForUpdate).
 * Stažení → ověření SHA-256 → PackageInstaller. Jako device owner se instaluje bez dotazu.
 */
object Updater {
    private const val TAG = "ChytrolinUpdater"
    private const val INTERVAL_MS = 6 * 60 * 60 * 1000L
    private const val FIRST_CHECK_MS = 60 * 1000L
    private val running = AtomicBoolean(false)
    private val handler = Handler(Looper.getMainLooper())

    fun schedule(context: Context) {
        val app = context.applicationContext
        val tick = object : Runnable {
            override fun run() {
                checkNow(app)
                handler.postDelayed(this, INTERVAL_MS)
            }
        }
        handler.removeCallbacksAndMessages(null)
        handler.postDelayed(tick, FIRST_CHECK_MS)
    }

    fun checkNow(context: Context) {
        if (!running.compareAndSet(false, true)) return
        val app = context.applicationContext
        Thread {
            try {
                check(app)
            } catch (e: Exception) {
                Log.w(TAG, "Kontrola aktualizace selhala: ${e.message}")
            } finally {
                running.set(false)
            }
        }.start()
    }

    private fun check(context: Context) {
        val base = Uri.parse(BuildConfig.BASE_URL)
        val json = JSONObject(httpGetText("${BuildConfig.BASE_URL}/apk/latest.json"))
        val code = json.getInt("versionCode")
        if (code <= BuildConfig.VERSION_CODE) {
            Log.i(TAG, "Aktuální verze ($code ≤ ${BuildConfig.VERSION_CODE})")
            return
        }
        val url = Uri.parse(json.getString("url"))
        require(url.scheme == base.scheme && url.host == base.host) { "APK musí být z vlastní domény" }
        val expected = json.getString("sha256").lowercase()

        val file = File(context.cacheDir, "update.apk")
        download(url.toString(), file)
        val actual = sha256(file)
        if (actual != expected) {
            file.delete()
            throw IllegalStateException("Nesouhlasí SHA-256 ($actual ≠ $expected)")
        }
        Log.i(TAG, "Instaluji verzi $code")
        install(context, file)
    }

    private fun httpGetText(url: String): String {
        val c = URL(url).openConnection() as HttpURLConnection
        c.connectTimeout = 10_000
        c.readTimeout = 20_000
        c.useCaches = false
        try {
            if (c.responseCode != 200) throw IllegalStateException("HTTP ${c.responseCode} pro $url")
            return c.inputStream.bufferedReader().use { it.readText() }
        } finally {
            c.disconnect()
        }
    }

    private fun download(url: String, dest: File) {
        val c = URL(url).openConnection() as HttpURLConnection
        c.connectTimeout = 15_000
        c.readTimeout = 60_000
        try {
            if (c.responseCode != 200) throw IllegalStateException("HTTP ${c.responseCode} při stahování APK")
            c.inputStream.use { input -> dest.outputStream().use { input.copyTo(it) } }
        } finally {
            c.disconnect()
        }
    }

    private fun sha256(file: File): String {
        val md = MessageDigest.getInstance("SHA-256")
        file.inputStream().use { input ->
            val buf = ByteArray(64 * 1024)
            while (true) {
                val n = input.read(buf)
                if (n < 0) break
                md.update(buf, 0, n)
            }
        }
        return md.digest().joinToString("") { "%02x".format(it) }
    }

    private fun install(context: Context, apk: File) {
        val installer = context.packageManager.packageInstaller
        val params = PackageInstaller.SessionParams(PackageInstaller.SessionParams.MODE_FULL_INSTALL).apply {
            setAppPackageName(context.packageName)
            if (Build.VERSION.SDK_INT >= 31) setRequireUserAction(PackageInstaller.SessionParams.USER_ACTION_NOT_REQUIRED)
        }
        val sessionId = installer.createSession(params)
        installer.openSession(sessionId).use { session ->
            apk.inputStream().use { input ->
                session.openWrite("chytrolin.apk", 0, apk.length()).use { out ->
                    input.copyTo(out)
                    session.fsync(out)
                }
            }
            val intent = Intent(context, InstallResultReceiver::class.java)
            val flags = PendingIntent.FLAG_UPDATE_CURRENT or (if (Build.VERSION.SDK_INT >= 31) PendingIntent.FLAG_MUTABLE else 0)
            val pi = PendingIntent.getBroadcast(context, sessionId, intent, flags)
            session.commit(pi.intentSender)
        }
    }
}
