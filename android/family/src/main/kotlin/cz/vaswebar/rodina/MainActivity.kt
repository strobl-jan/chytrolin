package cz.vaswebar.rodina

import android.Manifest
import android.annotation.SuppressLint
import android.app.Activity
import android.content.ActivityNotFoundException
import android.content.Intent
import android.content.pm.PackageManager
import android.graphics.Color
import android.net.Uri
import android.os.Build
import android.os.Bundle
import android.provider.Settings
import android.util.TypedValue
import android.view.Gravity
import android.view.View
import android.view.WindowInsets
import android.webkit.CookieManager
import android.webkit.PermissionRequest
import android.webkit.ValueCallback
import android.webkit.WebChromeClient
import android.webkit.WebResourceError
import android.webkit.WebResourceRequest
import android.webkit.WebSettings
import android.webkit.WebView
import android.webkit.WebViewClient
import android.widget.Button
import android.widget.FrameLayout
import android.widget.LinearLayout
import android.widget.TextView

/**
 * Rodinná appka: webová část /rodina/ v okně aplikace. Navíc umí to, co web v telefonu neumí:
 * upozornění přes Firebase (viz RodinaBridge), výběr fotek a nahrávání hlasu.
 * Načítá jen vlastní doménu, odkazy jinam otevře v prohlížeči.
 */
class MainActivity : Activity() {

    private lateinit var root: FrameLayout
    private lateinit var offline: View
    private lateinit var webView: WebView
    private var pageFailed = false
    private var fileCallback: ValueCallback<Array<Uri>>? = null
    private var pendingMic: PermissionRequest? = null
    private var pendingNotify: (() -> Unit)? = null
    lateinit var bridge: RodinaBridge
        private set

    /** Poslední načtená stránka (bridge běží mimo hlavní vlákno, proto kopie). */
    @Volatile var currentUrl: String? = null
        private set

    private val baseUri: Uri by lazy { Uri.parse(BuildConfig.BASE_URL) }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        bridge = RodinaBridge(this)
        root = FrameLayout(this)
        // Android 15 kreslí přes celou obrazovku: odsadíme lištu nahoře, dole i klávesnici
        root.setOnApplyWindowInsetsListener { v, insets ->
            val bars = insets.getInsets(WindowInsets.Type.systemBars())
            val ime = insets.getInsets(WindowInsets.Type.ime())
            v.setPadding(bars.left, bars.top, bars.right, maxOf(bars.bottom, ime.bottom))
            WindowInsets.CONSUMED
        }
        offline = buildOfflineView()
        offline.visibility = View.GONE
        root.addView(offline)
        setContentView(root)
        createWebView()
        webView.loadUrl(startUrl(intent))
    }

    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        // Ťuknutí na upozornění, když už appka běží
        if (intent.hasExtra(EXTRA_URL)) webView.loadUrl(startUrl(intent))
    }

    private fun startUrl(intent: Intent?): String {
        val path = intent?.getStringExtra(EXTRA_URL)?.takeIf { it.startsWith("/rodina/") } ?: "/rodina/"
        return BuildConfig.BASE_URL + path
    }

    @SuppressLint("SetJavaScriptEnabled", "JavascriptInterface")
    private fun createWebView() {
        val wv = WebView(this)
        WebView.setWebContentsDebuggingEnabled(BuildConfig.DEBUG)
        with(wv.settings) {
            javaScriptEnabled = true
            domStorageEnabled = true
            mediaPlaybackRequiresUserGesture = false
            allowFileAccess = false
            allowContentAccess = false
            cacheMode = WebSettings.LOAD_DEFAULT
            userAgentString = "$userAgentString RodinaApp/${BuildConfig.VERSION_NAME}"
        }
        CookieManager.getInstance().setAcceptCookie(true)
        wv.setBackgroundColor(Color.parseColor("#E6F4EA"))
        wv.addJavascriptInterface(bridge, "RodinaAndroid")
        wv.webViewClient = Client()
        wv.webChromeClient = Chrome()
        root.addView(wv, 0, FrameLayout.LayoutParams(-1, -1))
        webView = wv
    }

    fun isOwnUrl(url: Uri?): Boolean =
        url != null && url.scheme == baseUri.scheme && url.host == baseUri.host && url.port == baseUri.port

    /** Spustí JS v aktuální stránce (jen na vlastní doméně). */
    fun evalJs(script: String) {
        runOnUiThread { if (isOwnUrl(webView.url?.let(Uri::parse))) webView.evaluateJavascript(script, null) }
    }

    private inner class Client : WebViewClient() {
        override fun shouldOverrideUrlLoading(view: WebView, request: WebResourceRequest): Boolean {
            if (isOwnUrl(request.url)) return false
            if (request.isForMainFrame && request.url.scheme in setOf("https", "http", "mailto", "tel")) {
                try { startActivity(Intent(Intent.ACTION_VIEW, request.url)) } catch (_: ActivityNotFoundException) { }
            }
            return true
        }

        override fun onPageStarted(view: WebView, url: String?, favicon: android.graphics.Bitmap?) {
            pageFailed = false
            currentUrl = url
        }

        override fun onPageFinished(view: WebView, url: String?) {
            currentUrl = url
            if (!pageFailed) {
                offline.visibility = View.GONE
                CookieManager.getInstance().flush()
            }
        }

        override fun onReceivedError(view: WebView, request: WebResourceRequest, error: WebResourceError) {
            if (request.isForMainFrame) {
                pageFailed = true
                offline.visibility = View.VISIBLE
            }
        }
    }

    private inner class Chrome : WebChromeClient() {
        // Výběr fotek z galerie / fotoaparátu (<input type=file>)
        override fun onShowFileChooser(view: WebView, callback: ValueCallback<Array<Uri>>, params: FileChooserParams): Boolean {
            fileCallback?.onReceiveValue(null)
            fileCallback = callback
            val intent = params.createIntent()
            if (params.mode == FileChooserParams.MODE_OPEN_MULTIPLE) intent.putExtra(Intent.EXTRA_ALLOW_MULTIPLE, true)
            return try {
                startActivityForResult(intent, REQ_FILE)
                true
            } catch (_: ActivityNotFoundException) {
                fileCallback = null
                false
            }
        }

        // Mikrofon pro hlasovou zprávu – web o něj požádá až po stisku „Nahrát“
        override fun onPermissionRequest(request: PermissionRequest) {
            runOnUiThread {
                val wantsMic = PermissionRequest.RESOURCE_AUDIO_CAPTURE in request.resources
                if (!wantsMic || !isOwnUrl(request.origin)) { request.deny(); return@runOnUiThread }
                if (checkSelfPermission(Manifest.permission.RECORD_AUDIO) == PackageManager.PERMISSION_GRANTED) {
                    request.grant(arrayOf(PermissionRequest.RESOURCE_AUDIO_CAPTURE))
                } else {
                    pendingMic?.deny()
                    pendingMic = request
                    requestPermissions(arrayOf(Manifest.permission.RECORD_AUDIO), REQ_MIC)
                }
            }
        }
    }

    @Deprecated("Deprecated in Java")
    override fun onActivityResult(requestCode: Int, resultCode: Int, data: Intent?) {
        if (requestCode != REQ_FILE) { super.onActivityResult(requestCode, resultCode, data); return }
        val cb = fileCallback ?: return
        fileCallback = null
        if (resultCode != RESULT_OK || data == null) { cb.onReceiveValue(null); return }
        val clip = data.clipData
        val uris = if (clip != null) Array(clip.itemCount) { clip.getItemAt(it).uri } else data.data?.let { arrayOf(it) }
        cb.onReceiveValue(uris)
    }

    /** Povolení upozornění (Android 13+). Po odpovědi uživatele zavolá next. */
    fun askNotificationPermission(next: () -> Unit) {
        runOnUiThread {
            if (Build.VERSION.SDK_INT < 33 || checkSelfPermission(Manifest.permission.POST_NOTIFICATIONS) == PackageManager.PERMISSION_GRANTED) {
                next(); return@runOnUiThread
            }
            pendingNotify = next
            requestPermissions(arrayOf(Manifest.permission.POST_NOTIFICATIONS), REQ_NOTIFY)
        }
    }

    fun notificationsAllowed(): Boolean =
        getSystemService(android.app.NotificationManager::class.java).areNotificationsEnabled()

    fun openNotificationSettings() {
        runOnUiThread {
            startActivity(Intent(Settings.ACTION_APP_NOTIFICATION_SETTINGS).putExtra(Settings.EXTRA_APP_PACKAGE, packageName))
        }
    }

    override fun onRequestPermissionsResult(requestCode: Int, permissions: Array<out String>, grantResults: IntArray) {
        val granted = grantResults.isNotEmpty() && grantResults[0] == PackageManager.PERMISSION_GRANTED
        when (requestCode) {
            REQ_MIC -> {
                val req = pendingMic; pendingMic = null
                if (granted) req?.grant(arrayOf(PermissionRequest.RESOURCE_AUDIO_CAPTURE)) else req?.deny()
            }
            REQ_NOTIFY -> { val next = pendingNotify; pendingNotify = null; next?.invoke() }
        }
    }

    @Deprecated("Deprecated in Java")
    override fun onBackPressed() {
        // Zpět funguje v appce (záložky, dialogy); na začátku appku jen schová
        if (webView.canGoBack()) webView.goBack() else moveTaskToBack(true)
    }

    override fun onPause() {
        super.onPause()
        CookieManager.getInstance().flush()
    }

    override fun onDestroy() {
        pendingMic?.deny()
        fileCallback?.onReceiveValue(null)
        webView.destroy()
        super.onDestroy()
    }

    private fun buildOfflineView(): View {
        val dp = { v: Float -> TypedValue.applyDimension(TypedValue.COMPLEX_UNIT_DIP, v, resources.displayMetrics).toInt() }
        val box = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            gravity = Gravity.CENTER
            setPadding(dp(32f), dp(32f), dp(32f), dp(32f))
            setBackgroundColor(Color.parseColor("#E6F4EA"))
            isClickable = true
        }
        box.addView(TextView(this).apply {
            text = getString(R.string.offline_title); textSize = 22f; gravity = Gravity.CENTER
            setTextColor(Color.parseColor("#1D3B33"))
        })
        box.addView(TextView(this).apply {
            text = getString(R.string.offline_detail); textSize = 17f; gravity = Gravity.CENTER
            setTextColor(Color.parseColor("#4A5F58")); setPadding(0, dp(12f), 0, dp(24f))
        })
        box.addView(Button(this).apply {
            text = getString(R.string.retry); textSize = 18f
            setOnClickListener { webView.reload() }
        })
        return box
    }

    companion object {
        const val EXTRA_URL = "url"
        private const val REQ_FILE = 1
        private const val REQ_MIC = 2
        private const val REQ_NOTIFY = 3
    }
}
