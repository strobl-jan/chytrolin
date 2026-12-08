package cz.vaswebar.rodina

import android.app.Notification
import android.app.NotificationManager
import android.app.PendingIntent
import android.content.Intent
import com.google.firebase.messaging.FirebaseMessagingService
import com.google.firebase.messaging.RemoteMessage

/** Přijaté upozornění ze serveru (datová zpráva {title, body, url, tag}) zobrazí v liště. */
class PushService : FirebaseMessagingService() {

    override fun onMessageReceived(message: RemoteMessage) {
        val d = message.data
        val title = d["title"]?.takeIf { it.isNotBlank() } ?: getString(R.string.app_name)
        val body = d["body"] ?: ""
        val url = d["url"]?.takeIf { it.startsWith("/rodina/") } ?: "/rodina/"
        val tag = d["tag"]?.takeIf { it.isNotBlank() }

        val open = Intent(this, MainActivity::class.java)
            .putExtra(MainActivity.EXTRA_URL, url)
            .addFlags(Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TOP)
        val pi = PendingIntent.getActivity(this, (tag ?: url).hashCode(), open,
            PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE)

        val n = Notification.Builder(this, Push.CHANNEL_ID)
            .setSmallIcon(R.drawable.ic_notification)
            .setColor(getColor(R.color.accent))
            .setContentTitle(title)
            .setContentText(body)
            .setStyle(Notification.BigTextStyle().bigText(body))
            .setContentIntent(pi)
            .setAutoCancel(true)
            .setCategory(Notification.CATEGORY_MESSAGE)
            .build()
        // Stejný tag nahradí starší upozornění (např. stav tabletu), jinak každé zvlášť
        getSystemService(NotificationManager::class.java)
            .notify(tag, if (tag != null) 1 else System.currentTimeMillis().toInt(), n)
    }

    override fun onNewToken(token: String) {
        // Server se o novém tokenu dozví při příštím otevření appky (webová část ho odešle)
        Push.saveToken(this, token)
    }
}
