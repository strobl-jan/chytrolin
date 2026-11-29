package cz.vaswebar.chytrolin

import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent

/**
 * Po startu tabletu a po aktualizaci APK spustí aplikaci.
 * (Aplikace je zároveň domovskou obrazovkou, takže by naběhla i tak – tohle je pojistka.)
 */
class BootReceiver : BroadcastReceiver() {
    override fun onReceive(context: Context, intent: Intent) {
        if (intent.action == Intent.ACTION_BOOT_COMPLETED || intent.action == Intent.ACTION_MY_PACKAGE_REPLACED) {
            context.startActivity(
                Intent(context, MainActivity::class.java).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)
            )
        }
    }
}
