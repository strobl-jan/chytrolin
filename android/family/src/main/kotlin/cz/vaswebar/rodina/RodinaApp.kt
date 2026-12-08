package cz.vaswebar.rodina

import android.app.Application
import android.app.NotificationChannel
import android.app.NotificationManager

/** Start procesu: kanál upozornění a Firebase (pokud už ho server jednou poslal). */
class RodinaApp : Application() {
    override fun onCreate() {
        super.onCreate()
        val nm = getSystemService(NotificationManager::class.java)
        val channel = NotificationChannel(Push.CHANNEL_ID, getString(R.string.channel_name), NotificationManager.IMPORTANCE_HIGH)
        channel.description = getString(R.string.channel_desc)
        nm.createNotificationChannel(channel)
        Push.initFromSaved(this)
    }
}
