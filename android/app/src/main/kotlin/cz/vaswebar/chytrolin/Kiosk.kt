package cz.vaswebar.chytrolin

import android.Manifest
import android.app.Activity
import android.app.ActivityManager
import android.app.admin.DevicePolicyManager
import android.content.ComponentName
import android.content.Context
import android.content.Intent
import android.content.IntentFilter
import android.util.Log

/**
 * Nastavení kiosku přes device ownera (viz docs/TABLET_SETUP.md):
 *  - aplikace smí do lock task módu (nedá se z ní odejít, není vidět lišta ani tlačítka),
 *  - je trvalou domovskou obrazovkou (po startu tabletu naběhne sama),
 *  - mikrofon je povolený bez dotazu,
 *  - zámek obrazovky a stavová lišta jsou vypnuté.
 * Bez device ownera aplikace funguje jako běžná (pro vývoj).
 */
object Kiosk {

    fun configure(activity: Activity) {
        val dpm = activity.getSystemService(Context.DEVICE_POLICY_SERVICE) as DevicePolicyManager
        if (!dpm.isDeviceOwnerApp(activity.packageName)) {
            Log.i(MainActivity.TAG, "Není device owner – kiosk jen částečně")
            return
        }
        val admin = ComponentName(activity, KioskAdminReceiver::class.java)
        try {
            dpm.setLockTaskPackages(admin, arrayOf(activity.packageName))
            // V lock task módu nechat jen nic – žádná lišta, žádné tlačítko Domů/Přehled
            dpm.setLockTaskFeatures(admin, DevicePolicyManager.LOCK_TASK_FEATURE_NONE)

            val home = IntentFilter(Intent.ACTION_MAIN).apply {
                addCategory(Intent.CATEGORY_HOME)
                addCategory(Intent.CATEGORY_DEFAULT)
            }
            dpm.addPersistentPreferredActivity(admin, home, ComponentName(activity, MainActivity::class.java))

            dpm.setPermissionGrantState(admin, activity.packageName, Manifest.permission.RECORD_AUDIO,
                DevicePolicyManager.PERMISSION_GRANT_STATE_GRANTED)
            dpm.setKeyguardDisabled(admin, true)
            dpm.setStatusBarDisabled(admin, true)
        } catch (e: Exception) {
            Log.e(MainActivity.TAG, "Nastavení kiosku selhalo", e)
        }
    }

    /** Po servisním odchodu (PIN) se aplikace znovu nepřipne, dokud se nerestartuje. */
    @Volatile private var suspended = false
    @Volatile private var pinAsked = false

    /**
     * Device owner → plný kiosk (lock task bez dotazu).
     * Bez device ownera → Androidí „Připnutí aplikace“: systém se jednou zeptá, pak se z aplikace
     * omylem neodejde (odepnutí jen záměrně podržením Zpět + Přehled). Ptáme se jen jednou za spuštění.
     */
    fun enterLockTask(activity: Activity) {
        if (suspended) return
        val dpm = activity.getSystemService(Context.DEVICE_POLICY_SERVICE) as DevicePolicyManager
        val am = activity.getSystemService(Context.ACTIVITY_SERVICE) as ActivityManager
        if (am.lockTaskModeState != ActivityManager.LOCK_TASK_MODE_NONE) return
        val permitted = dpm.isLockTaskPermitted(activity.packageName)
        if (!permitted && pinAsked) return
        pinAsked = true
        try { activity.startLockTask() } catch (e: Exception) { Log.e(MainActivity.TAG, "startLockTask", e) }
    }

    fun leaveLockTask(activity: Activity) {
        suspended = true
        try { activity.stopLockTask() } catch (e: Exception) { Log.e(MainActivity.TAG, "stopLockTask", e) }
        val dpm = activity.getSystemService(Context.DEVICE_POLICY_SERVICE) as DevicePolicyManager
        if (dpm.isDeviceOwnerApp(activity.packageName)) {
            val admin = ComponentName(activity, KioskAdminReceiver::class.java)
            try { dpm.setStatusBarDisabled(admin, false) } catch (_: Exception) { }
        }
    }
}
