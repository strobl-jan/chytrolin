package cz.vaswebar.chytrolin

import android.app.admin.DeviceAdminReceiver

/** Device admin / device owner (nastavuje se přes adb, viz docs/TABLET_SETUP.md). */
class KioskAdminReceiver : DeviceAdminReceiver()
