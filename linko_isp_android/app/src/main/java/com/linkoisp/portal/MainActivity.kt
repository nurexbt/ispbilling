package com.linkoisp.portal

import android.Manifest
import android.annotation.SuppressLint
import android.app.Activity
import android.app.DownloadManager
import android.bluetooth.BluetoothAdapter
import android.bluetooth.BluetoothDevice
import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import android.content.IntentFilter
import android.content.res.ColorStateList
import android.graphics.Bitmap
import android.net.Uri
import android.os.Build
import android.os.Bundle
import android.os.Environment
import android.os.Message
import android.print.PrintAttributes
import android.print.PrintManager
import android.view.LayoutInflater
import android.view.View
import android.view.ViewGroup
import android.webkit.CookieManager
import android.webkit.JavascriptInterface
import android.webkit.URLUtil
import android.webkit.ValueCallback
import android.webkit.WebChromeClient
import android.webkit.WebResourceError
import android.webkit.WebResourceRequest
import android.webkit.WebSettings
import android.webkit.WebView
import android.webkit.WebViewClient
import android.widget.ArrayAdapter
import android.widget.ImageButton
import android.widget.ImageView
import android.widget.LinearLayout
import android.widget.ListView
import android.widget.ProgressBar
import android.widget.RadioButton
import android.widget.RadioGroup
import android.widget.TextView
import android.widget.Toast
import androidx.activity.OnBackPressedCallback
import androidx.activity.result.contract.ActivityResultContracts
import androidx.appcompat.app.AlertDialog
import androidx.appcompat.app.AppCompatActivity
import androidx.core.content.ContextCompat
import androidx.swiperefreshlayout.widget.SwipeRefreshLayout
import com.google.android.material.bottomsheet.BottomSheetDialog
import com.google.android.material.button.MaterialButton
import com.google.android.material.dialog.MaterialAlertDialogBuilder
import com.google.android.material.materialswitch.MaterialSwitch
import com.google.android.material.textfield.TextInputEditText
import org.json.JSONObject
import java.net.HttpURLConnection
import java.net.URL
import java.util.concurrent.Executors
import java.util.concurrent.ScheduledExecutorService
import java.util.concurrent.ScheduledFuture
import java.util.concurrent.TimeUnit

class MainActivity : AppCompatActivity() {

    private lateinit var webView: WebView
    private lateinit var swipeRefresh: SwipeRefreshLayout
    private lateinit var pageProgress: ProgressBar
    private lateinit var errorOverlay: LinearLayout
    private lateinit var tvErrorUrl: TextView
    private lateinit var tvServerHost: TextView
    private lateinit var tvPrinterStatus: TextView
    private lateinit var ivPrinterDot: ImageView
    private lateinit var layoutPrintBar: LinearLayout

    private lateinit var printerManager: BluetoothPrinterManager
    private val netExecutor = Executors.newSingleThreadExecutor()
    private val pollScheduler: ScheduledExecutorService = Executors.newSingleThreadScheduledExecutor()
    private var pollFuture: ScheduledFuture<*>? = null
    @Volatile
    private var cachedUserAgent: String = "LinkoISP-Android"

    private var filePathCallback: ValueCallback<Array<Uri>>? = null
    private var pendingBtAction: (() -> Unit)? = null
    private var pendingPosPrintUrl: String? = null
    private var pendingPreviewBtPrint: Boolean = false

    private val notifPermissionLauncher = registerForActivityResult(
        ActivityResultContracts.RequestPermission()
    ) { granted ->
        if (granted) {
            triggerImmediateTicketPoll()
        }
    }

    private val fileChooserLauncher = registerForActivityResult(
        ActivityResultContracts.StartActivityForResult()
    ) { result ->
        val uris: Array<Uri>? = if (result.resultCode == Activity.RESULT_OK) {
            result.data?.let { intent ->
                intent.clipData?.let { clip ->
                    Array(clip.itemCount) { idx -> clip.getItemAt(idx).uri }
                } ?: intent.data?.let { arrayOf(it) }
            }
        } else null
        filePathCallback?.onReceiveValue(uris)
        filePathCallback = null
    }

    private val btPermissionLauncher = registerForActivityResult(
        ActivityResultContracts.RequestMultiplePermissions()
    ) { grants ->
        val allGranted = grants.values.all { it }
        if (allGranted) {
            pendingBtAction?.invoke()
        } else {
            Toast.makeText(this, "Bluetooth permission denied", Toast.LENGTH_SHORT).show()
        }
        pendingBtAction = null
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        setContentView(R.layout.activity_main)

        printerManager = BluetoothPrinterManager(this)

        webView = findViewById(R.id.portalWebView)
        swipeRefresh = findViewById(R.id.swipeRefresh)
        pageProgress = findViewById(R.id.pageProgress)
        errorOverlay = findViewById(R.id.errorOverlay)
        tvErrorUrl = findViewById(R.id.tvErrorUrl)
        tvServerHost = findViewById(R.id.tvServerHost)
        tvPrinterStatus = findViewById(R.id.tvPrinterStatus)
        ivPrinterDot = findViewById(R.id.ivPrinterDot)
        layoutPrintBar = findViewById(R.id.layoutPrintBar)

        findViewById<View>(R.id.btnPrinterManager).setOnClickListener {
            ensureBluetoothPermissions { showBluetoothPrinterDialog() }
        }
        findViewById<MaterialButton>(R.id.btnPrintThermal).setOnClickListener {
            printOpenPreviewToBluetooth()
        }
        findViewById<MaterialButton>(R.id.btnPrintSystem).setOnClickListener {
            printCurrentWebViewWithSystemManager()
        }
        findViewById<ImageButton>(R.id.btnPrintBarBack).setOnClickListener {
            if (webView.canGoBack()) {
                webView.goBack()
            } else {
                layoutPrintBar.visibility = View.GONE
            }
        }
        findViewById<ImageButton>(R.id.btnRefresh).setOnClickListener {
            errorOverlay.visibility = View.GONE
            webView.reload()
        }
        findViewById<ImageButton>(R.id.btnSettings).setOnClickListener {
            showServerSettingsDialog()
        }
        findViewById<MaterialButton>(R.id.btnRetry).setOnClickListener {
            loadPortalUrl(AppPrefs.getPortalUrl(this))
        }
        findViewById<MaterialButton>(R.id.btnChangeServer).setOnClickListener {
            showServerSettingsDialog()
        }

        swipeRefresh.setColorSchemeColors(ContextCompat.getColor(this, R.color.primary))
        swipeRefresh.setOnRefreshListener {
            errorOverlay.visibility = View.GONE
            webView.reload()
        }

        setupWebView()
        cachedUserAgent = webView.settings.userAgentString
        updatePrinterStatusPill()
        TicketNotificationHelper.ensureChannel(this)
        TicketNotificationHelper.scheduleBackgroundPolling(this)
        TicketNotificationHelper.startMonitorService(this)
        requestNotificationPermissionIfNeeded()

        onBackPressedDispatcher.addCallback(this, object : OnBackPressedCallback(true) {
            override fun handleOnBackPressed() {
                if (webView.canGoBack()) {
                    webView.goBack()
                } else {
                    isEnabled = false
                    onBackPressedDispatcher.onBackPressed()
                }
            }
        })

        // Auto-reconnect previously paired Bluetooth printer silently if permissions are granted
        val savedMac = AppPrefs.getPrinterMac(this)
        val savedName = AppPrefs.getPrinterName(this)
        if (!savedMac.isNullOrBlank() && !savedName.isNullOrBlank()
            && BluetoothPrinterManager.hasPermissions(this) && printerManager.isBluetoothEnabled()
        ) {
            printerManager.connect(savedMac, savedName) { _, _ -> updatePrinterStatusPill() }
        }

        if (!AppPrefs.isUrlConfigured(this)) {
            showServerSettingsDialog(isFirstLaunch = true)
        } else if (intent?.getBooleanExtra(TicketNotificationHelper.EXTRA_OPEN_TICKETS, false) == true) {
            openPathFromNotification(intent.getStringExtra(TicketNotificationHelper.EXTRA_OPEN_PATH))
        } else {
            loadPortalUrl(AppPrefs.getPortalUrl(this))
        }
    }

    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        setIntent(intent)
        if (intent.getBooleanExtra(TicketNotificationHelper.EXTRA_OPEN_TICKETS, false) && AppPrefs.isUrlConfigured(this)) {
            openPathFromNotification(intent.getStringExtra(TicketNotificationHelper.EXTRA_OPEN_PATH))
        }
    }

    override fun onResume() {
        super.onResume()
        startForegroundTicketPolling()
    }

    override fun onPause() {
        stopForegroundTicketPolling()
        super.onPause()
    }

    override fun onDestroy() {
        stopForegroundTicketPolling()
        pollScheduler.shutdownNow()
        super.onDestroy()
    }

    private fun openPathFromNotification(explicitPath: String?) {
        val base = AppPrefs.getPortalUrl(this)
        val path = explicitPath?.trim()?.trimStart('/')?.takeIf { it.isNotEmpty() }
            ?: AppPrefs.getTicketsPath(this)
        loadPortalUrl("$base/$path")
    }

    private fun requestNotificationPermissionIfNeeded() {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU
            && AppPrefs.isTicketNotificationsEnabled(this)
            && !TicketNotificationHelper.hasNotificationPermission(this)
        ) {
            notifPermissionLauncher.launch(Manifest.permission.POST_NOTIFICATIONS)
        }
    }

    private fun startForegroundTicketPolling() {
        stopForegroundTicketPolling()
        if (!AppPrefs.isTicketNotificationsEnabled(this)) return
        pollFuture = pollScheduler.scheduleAtFixedRate({
            TicketNotificationHelper.pollAndNotify(applicationContext, cachedUserAgent)
        }, 3, 20, TimeUnit.SECONDS)
    }

    private fun stopForegroundTicketPolling() {
        pollFuture?.cancel(false)
        pollFuture = null
    }

    private fun triggerImmediateTicketPoll() {
        if (!AppPrefs.isTicketNotificationsEnabled(this)) return
        netExecutor.execute {
            TicketNotificationHelper.pollAndNotify(applicationContext, cachedUserAgent)
        }
    }

    @SuppressLint("SetJavaScriptEnabled")
    private fun setupWebView() {
        val cookieManager = CookieManager.getInstance()
        cookieManager.setAcceptCookie(true)
        cookieManager.setAcceptThirdPartyCookies(webView, true)

        webView.settings.apply {
            javaScriptEnabled = true
            domStorageEnabled = true
            databaseEnabled = true
            allowFileAccess = true
            setSupportMultipleWindows(true)
            javaScriptCanOpenWindowsAutomatically = true
            useWideViewPort = true
            loadWithOverviewMode = true
            builtInZoomControls = true
            displayZoomControls = false
            mixedContentMode = WebSettings.MIXED_CONTENT_COMPATIBILITY_MODE
            cacheMode = WebSettings.LOAD_DEFAULT
        }

        webView.addJavascriptInterface(LinkoJsBridge(), "LinkoPrinter")

        webView.setDownloadListener { url, userAgent, contentDisposition, mimetype, _ ->
            try {
                val request = DownloadManager.Request(Uri.parse(url))
                request.setMimeType(mimetype)
                val cookies = CookieManager.getInstance().getCookie(url)
                if (!cookies.isNullOrEmpty()) request.addRequestHeader("Cookie", cookies)
                request.addRequestHeader("User-Agent", userAgent)
                request.setDescription("Downloading from Linko ISP")
                val filename = URLUtil.guessFileName(url, contentDisposition, mimetype)
                request.setTitle(filename)
                request.setNotificationVisibility(DownloadManager.Request.VISIBILITY_VISIBLE_NOTIFY_COMPLETED)
                request.setDestinationInExternalPublicDir(Environment.DIRECTORY_DOWNLOADS, filename)
                val dm = getSystemService(Context.DOWNLOAD_SERVICE) as DownloadManager
                dm.enqueue(request)
                Toast.makeText(this, "Downloading $filename...", Toast.LENGTH_SHORT).show()
            } catch (e: Throwable) {
                Toast.makeText(this, "Download failed: ${e.message}", Toast.LENGTH_SHORT).show()
            }
        }

        webView.webViewClient = object : WebViewClient() {
            override fun shouldOverrideUrlLoading(view: WebView?, request: WebResourceRequest?): Boolean {
                val url = request?.url?.toString() ?: return false
                return handleCustomUrlOrPrint(url)
            }

            override fun onPageStarted(view: WebView?, url: String?, favicon: Bitmap?) {
                errorOverlay.visibility = View.GONE
                pageProgress.visibility = View.VISIBLE
                layoutPrintBar.visibility = if (isPrintablePageUrl(url)) View.VISIBLE else View.GONE
            }

            override fun onPageFinished(view: WebView?, url: String?) {
                swipeRefresh.isRefreshing = false
                pageProgress.visibility = View.GONE
                CookieManager.getInstance().flush()
                if (url != null && url.contains("logout.php", ignoreCase = true)) {
                    AppPrefs.clearMonitorToken(this@MainActivity)
                }
                triggerImmediateTicketPoll()

                val isPrintable = isPrintablePageUrl(url)
                layoutPrintBar.visibility = if (isPrintable) View.VISIBLE else View.GONE

                // Override window.print() inside printable pages so in-page print buttons work in Android
                if (url != null && isPrintable) {
                    val jsCall = if (isPosPrintUrl(url)) {
                        "LinkoPrinter.printCurrentPreview();"
                    } else {
                        "LinkoPrinter.triggerSystemPrint();"
                    }
                    view?.evaluateJavascript(
                        "(function(){ window.print = function(){ if(window.LinkoPrinter){ $jsCall } }; })();",
                        null
                    )
                }
            }

            override fun onReceivedError(
                view: WebView?,
                request: WebResourceRequest?,
                error: WebResourceError?
            ) {
                if (request?.isForMainFrame == true) {
                    swipeRefresh.isRefreshing = false
                    pageProgress.visibility = View.GONE
                    tvErrorUrl.text = AppPrefs.getPortalUrl(this@MainActivity)
                    errorOverlay.visibility = View.VISIBLE
                }
            }
        }

        webView.webChromeClient = object : WebChromeClient() {
            override fun onProgressChanged(view: WebView?, newProgress: Int) {
                pageProgress.progress = newProgress
                if (newProgress >= 100) {
                    pageProgress.visibility = View.GONE
                }
            }

            override fun onShowFileChooser(
                webView: WebView?,
                filePathCallback: ValueCallback<Array<Uri>>?,
                fileChooserParams: FileChooserParams?
            ): Boolean {
                this@MainActivity.filePathCallback?.onReceiveValue(null)
                this@MainActivity.filePathCallback = filePathCallback
                return try {
                    val intent = fileChooserParams?.createIntent() ?: Intent(Intent.ACTION_GET_CONTENT).apply {
                        addCategory(Intent.CATEGORY_OPENABLE)
                        type = "*/*"
                    }
                    fileChooserLauncher.launch(intent)
                    true
                } catch (_: Throwable) {
                    this@MainActivity.filePathCallback = null
                    false
                }
            }

            // Catch target="_blank" and window.open(...) popups (invoices, receipts, etc.)
            override fun onCreateWindow(
                view: WebView?,
                isDialog: Boolean,
                isUserGesture: Boolean,
                resultMsg: Message?
            ): Boolean {
                val popupWebView = WebView(this@MainActivity)
                popupWebView.webViewClient = object : WebViewClient() {
                    override fun shouldOverrideUrlLoading(
                        pView: WebView?,
                        request: WebResourceRequest?
                    ): Boolean {
                        val targetUrl = request?.url?.toString() ?: return false
                        if (isPosPrintUrl(targetUrl) && AppPrefs.isDirectPosPrint(this@MainActivity)) {
                            handlePosPrintRequest(targetUrl)
                        } else {
                            webView.loadUrl(targetUrl)
                        }
                        pView?.post { pView.destroy() }
                        return true
                    }
                }
                val transport = resultMsg?.obj as? WebView.WebViewTransport ?: return false
                transport.webView = popupWebView
                resultMsg.sendToTarget()
                return true
            }
        }
    }

    private fun loadPortalUrl(url: String) {
        val clean = AppPrefs.normalizeUrl(url)
        tvServerHost.text = Uri.parse(clean).host ?: clean
        errorOverlay.visibility = View.GONE
        webView.loadUrl(clean)
    }

    private fun handleCustomUrlOrPrint(url: String): Boolean {
        if (url.startsWith("tel:", ignoreCase = true) || url.startsWith("mailto:", ignoreCase = true)) {
            startActivity(Intent(Intent.ACTION_VIEW, Uri.parse(url)))
            return true
        }
        if (isPosPrintUrl(url) && AppPrefs.isDirectPosPrint(this)) {
            handlePosPrintRequest(url)
            return true
        }
        return false
    }

    private fun isPrintablePageUrl(url: String?): Boolean {
        val lower = url?.lowercase() ?: return false
        return lower.contains("print_invoice.php")
            || lower.contains("print_receipt.php")
            || lower.contains("print_handover_receipt.php")
    }

    private fun isPosPrintUrl(url: String): Boolean {
        if (!isPrintablePageUrl(url)) return false
        val lower = url.lowercase()
        return lower.contains("format=pos") || lower.contains("type=pos")
    }

    private fun toJsonPrintUrl(posUrl: String): String {
        return posUrl
            .replace("format=pos", "format=json", ignoreCase = true)
            .replace("type=pos", "type=json", ignoreCase = true)
    }

    private fun handlePosPrintRequest(posUrl: String) {
        val hasPrinter = !AppPrefs.getPrinterMac(this).isNullOrBlank() || printerManager.isConnected()
        if (!hasPrinter) {
            pendingPosPrintUrl = posUrl
            MaterialAlertDialogBuilder(this)
                .setTitle("No Bluetooth Printer Set")
                .setMessage("Select a Bluetooth thermal printer to print this POS slip directly, or preview in screen.")
                .setPositiveButton("Connect Printer") { _, _ ->
                    ensureBluetoothPermissions { showBluetoothPrinterDialog() }
                }
                .setNeutralButton("Open Preview") { _, _ ->
                    pendingPosPrintUrl = null
                    webView.loadUrl(posUrl)
                }
                .setNegativeButton("Cancel") { _, _ ->
                    pendingPosPrintUrl = null
                }
                .show()
            return
        }

        ensureBluetoothPermissions {
            fetchPosAndPrint(toJsonPrintUrl(posUrl), posUrl)
        }
    }

    private fun fetchPosAndPrint(jsonUrl: String, fallbackHtmlUrl: String) {
        Toast.makeText(this, "Printing POS receipt...", Toast.LENGTH_SHORT).show()
        val userAgent = webView.settings.userAgentString
        netExecutor.execute {
            try {
                val (finalUrl, code, body) = fetchUrlFollowingRedirects(jsonUrl, userAgent)
                if (code !in 200..299) {
                    throw IllegalStateException("Server returned HTTP $code")
                }

                val cols = AppPrefs.getPaperCols(this)
                val trimmed = body.trimStart()
                val bytes: ByteArray
                val docLabel: String

                if (trimmed.startsWith("{")) {
                    val json = JSONObject(trimmed)
                    if (json.optString("status") != "success") {
                        throw IllegalStateException(json.optString("message", "Could not load receipt data"))
                    }
                    bytes = EscPosFormatter.buildFromPosJson(json, cols)
                    docLabel = json.optString("doc_number", "POS Slip")
                } else {
                    // Server returned HTML (e.g. live portal without format=json endpoint) -> parse slip directly
                    bytes = EscPosFormatter.buildFromHtml(body, finalUrl.ifBlank { fallbackHtmlUrl }, cols)
                    docLabel = "POS Slip"
                }

                printerManager.printBytes(bytes) { ok, msg ->
                    updatePrinterStatusPill()
                    if (ok) {
                        Toast.makeText(this, "$docLabel sent to printer", Toast.LENGTH_SHORT).show()
                    } else {
                        showBluetoothPrintFailedDialog(msg, fallbackHtmlUrl)
                    }
                }
            } catch (e: Throwable) {
                runOnUiThread {
                    Toast.makeText(
                        this,
                        e.message ?: "Opening receipt preview",
                        Toast.LENGTH_SHORT
                    ).show()
                    webView.loadUrl(fallbackHtmlUrl)
                }
            }
        }
    }

    private fun fetchUrlFollowingRedirects(startUrl: String, userAgent: String): Triple<String, Int, String> {
        var currentUrl = startUrl
        repeat(5) {
            val cookies = CookieManager.getInstance().getCookie(currentUrl) ?: ""
            val conn = (URL(currentUrl).openConnection() as HttpURLConnection).apply {
                instanceFollowRedirects = false
                requestMethod = "GET"
                connectTimeout = 10000
                readTimeout = 10000
                if (userAgent.isNotBlank()) setRequestProperty("User-Agent", userAgent)
                if (cookies.isNotEmpty()) setRequestProperty("Cookie", cookies)
            }
            val code = conn.responseCode
            if (code in listOf(301, 302, 303, 307, 308)) {
                val location = conn.getHeaderField("Location")
                conn.disconnect()
                if (location.isNullOrBlank()) {
                    throw IllegalStateException("Redirect location missing ($code)")
                }
                currentUrl = URL(URL(currentUrl), location).toString()
                return@repeat
            }
            val stream = if (code in 200..299) conn.inputStream else conn.errorStream
            val body = stream?.bufferedReader(Charsets.UTF_8)?.use { it.readText() } ?: ""
            conn.disconnect()
            return Triple(currentUrl, code, body)
        }
        throw IllegalStateException("Too many redirects")
    }

    private fun printOpenPreviewToBluetooth() {
        val hasPrinter = !AppPrefs.getPrinterMac(this).isNullOrBlank() || printerManager.isConnected()
        if (!hasPrinter) {
            pendingPreviewBtPrint = true
            ensureBluetoothPermissions { showBluetoothPrinterDialog() }
            return
        }

        ensureBluetoothPermissions {
            val currentUrl = webView.url ?: ""
            webView.evaluateJavascript("document.documentElement.outerHTML") { rawResult ->
                if (rawResult.isNullOrBlank() || rawResult == "null") {
                    Toast.makeText(this, "Could not read preview content", Toast.LENGTH_SHORT).show()
                    return@evaluateJavascript
                }
                val html = try {
                    org.json.JSONTokener(rawResult).nextValue() as? String
                } catch (_: Throwable) {
                    null
                }
                if (html.isNullOrBlank()) {
                    Toast.makeText(this, "Preview is empty", Toast.LENGTH_SHORT).show()
                    return@evaluateJavascript
                }
                try {
                    val cols = AppPrefs.getPaperCols(this)
                    val bytes = EscPosFormatter.buildFromHtml(html, currentUrl, cols)
                    printerManager.printBytes(bytes) { ok, msg ->
                        updatePrinterStatusPill()
                        if (ok) {
                            Toast.makeText(this, msg, Toast.LENGTH_SHORT).show()
                        } else {
                            showBluetoothPrintFailedDialog(msg, null)
                        }
                    }
                } catch (e: Throwable) {
                    Toast.makeText(this, e.message ?: "Unable to format slip", Toast.LENGTH_SHORT).show()
                }
            }
        }
    }

    private fun showBluetoothPrintFailedDialog(msg: String, fallbackHtmlUrl: String?) {
        val builder = AlertDialog.Builder(this)
            .setTitle("Bluetooth Print Failed")
            .setMessage("$msg\n\nCheck printer power/Bluetooth or retry.")
            .setPositiveButton("Printer Settings") { _, _ ->
                showBluetoothPrinterDialog()
            }
            .setNegativeButton("Close", null)
        if (!fallbackHtmlUrl.isNullOrBlank()) {
            builder.setNeutralButton("View Slip") { _, _ ->
                webView.loadUrl(fallbackHtmlUrl)
            }
        }
        builder.show()
    }

    private fun ensureBluetoothPermissions(onReady: () -> Unit) {
        if (BluetoothPrinterManager.hasPermissions(this)) {
            onReady()
        } else {
            pendingBtAction = onReady
            btPermissionLauncher.launch(BluetoothPrinterManager.requiredPermissions())
        }
    }

    private fun updatePrinterStatusPill() {
        val connected = printerManager.isConnected()
        val savedName = AppPrefs.getPrinterName(this)
        val dotColor = when {
            connected -> ContextCompat.getColor(this, R.color.success)
            !savedName.isNullOrBlank() -> ContextCompat.getColor(this, R.color.accent)
            else -> ContextCompat.getColor(this, R.color.warning)
        }
        ivPrinterDot.imageTintList = ColorStateList.valueOf(dotColor)
        tvPrinterStatus.text = when {
            connected -> printerManager.getConnectedName() ?: "Connected"
            !savedName.isNullOrBlank() -> savedName
            else -> getString(R.string.printer_not_connected)
        }
    }

    @SuppressLint("MissingPermission")
    private fun showBluetoothPrinterDialog() {
        if (!printerManager.isBluetoothSupported()) {
            Toast.makeText(this, "This device does not support Bluetooth.", Toast.LENGTH_LONG).show()
            return
        }
        if (!printerManager.isBluetoothEnabled()) {
            val enableBtIntent = Intent(BluetoothAdapter.ACTION_REQUEST_ENABLE)
            startActivity(enableBtIntent)
            Toast.makeText(this, "Enable Bluetooth and tap Printer again.", Toast.LENGTH_SHORT).show()
            return
        }

        val sheet = BottomSheetDialog(this)
        val view = LayoutInflater.from(this).inflate(R.layout.dialog_bluetooth_printer, null)
        sheet.setContentView(view)

        val tvStatus = view.findViewById<TextView>(R.id.tvBtCurrentStatus)
        val rgPaper = view.findViewById<RadioGroup>(R.id.rgPaperWidth)
        val rb58 = view.findViewById<RadioButton>(R.id.rb58mm)
        val rb80 = view.findViewById<RadioButton>(R.id.rb80mm)
        val btnScan = view.findViewById<MaterialButton>(R.id.btnScanBt)
        val btnTest = view.findViewById<MaterialButton>(R.id.btnTestPrint)
        val btnDisconnect = view.findViewById<MaterialButton>(R.id.btnDisconnectPrinter)
        val btnDone = view.findViewById<MaterialButton>(R.id.btnClosePrinterDialog)
        val lvDevices = view.findViewById<ListView>(R.id.lvBluetoothDevices)

        if (AppPrefs.getPaperCols(this) == 48) rb80.isChecked = true else rb58.isChecked = true
        rgPaper.setOnCheckedChangeListener { _, checkedId ->
            AppPrefs.setPaperCols(this, if (checkedId == R.id.rb80mm) 48 else 32)
        }

        fun refreshHeaderStatus() {
            val mac = printerManager.getConnectedMac() ?: AppPrefs.getPrinterMac(this)
            val name = printerManager.getConnectedName() ?: AppPrefs.getPrinterName(this)
            tvStatus.text = when {
                printerManager.isConnected() -> "Connected: $name ($mac)"
                !mac.isNullOrBlank() -> "Saved (Auto-Connect): $name ($mac)"
                else -> "Not connected — choose a paired printer below"
            }
            updatePrinterStatusPill()
        }
        refreshHeaderStatus()

        val items = mutableListOf<BtPrinterItem>()
        items.addAll(printerManager.getPairedPrinters())

        val adapter = object : ArrayAdapter<BtPrinterItem>(this, 0, items) {
            override fun getView(position: Int, convertView: View?, parent: ViewGroup): View {
                val row = convertView ?: LayoutInflater.from(context)
                    .inflate(R.layout.item_bluetooth_device, parent, false)
                val item = getItem(position)!!
                val tvName = row.findViewById<TextView>(R.id.tvDeviceName)
                val tvMac = row.findViewById<TextView>(R.id.tvDeviceMac)
                val tvBadge = row.findViewById<TextView>(R.id.tvDeviceBadge)

                tvName.text = item.name
                tvMac.text = "${item.mac} • ${if (item.isPaired) "Paired" else "Nearby"}"
                val isCurrent = item.mac == printerManager.getConnectedMac()
                tvBadge.text = if (isCurrent) "Connected" else "Connect"
                tvBadge.setBackgroundColor(
                    ContextCompat.getColor(
                        context,
                        if (isCurrent) R.color.success else R.color.primary
                    )
                )
                return row
            }
        }
        lvDevices.adapter = adapter

        val receiver = object : BroadcastReceiver() {
            override fun onReceive(ctx: Context?, intent: Intent?) {
                when (intent?.action) {
                    BluetoothDevice.ACTION_FOUND -> {
                        val dev: BluetoothDevice? = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
                            intent.getParcelableExtra(BluetoothDevice.EXTRA_DEVICE, BluetoothDevice::class.java)
                        } else {
                            @Suppress("DEPRECATION")
                            intent.getParcelableExtra(BluetoothDevice.EXTRA_DEVICE)
                        }
                        dev?.let {
                            val mac = it.address ?: return
                            if (items.none { existing -> existing.mac == mac }) {
                                val nm = try { it.name } catch (_: Throwable) { null } ?: "Bluetooth Device"
                                items.add(BtPrinterItem(nm, mac, false))
                                adapter.notifyDataSetChanged()
                            }
                        }
                    }
                    BluetoothAdapter.ACTION_DISCOVERY_FINISHED -> {
                        btnScan.isEnabled = true
                        btnScan.text = "Scan Nearby"
                    }
                }
            }
        }
        val filter = IntentFilter().apply {
            addAction(BluetoothDevice.ACTION_FOUND)
            addAction(BluetoothAdapter.ACTION_DISCOVERY_FINISHED)
        }
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
            registerReceiver(receiver, filter, Context.RECEIVER_NOT_EXPORTED)
        } else {
            registerReceiver(receiver, filter)
        }

        sheet.setOnDismissListener {
            printerManager.stopDiscovery()
            try { unregisterReceiver(receiver) } catch (_: Throwable) {}
        }

        lvDevices.setOnItemClickListener { _, _, pos, _ ->
            val selected = items[pos]
            tvStatus.text = "Connecting to ${selected.name}..."
            printerManager.connect(selected.mac, selected.name) { ok, msg ->
                Toast.makeText(this, msg, Toast.LENGTH_SHORT).show()
                refreshHeaderStatus()
                adapter.notifyDataSetChanged()
                if (ok && pendingPosPrintUrl != null) {
                    val pendingUrl = pendingPosPrintUrl!!
                    pendingPosPrintUrl = null
                    sheet.dismiss()
                    fetchPosAndPrint(toJsonPrintUrl(pendingUrl), pendingUrl)
                } else if (ok && pendingPreviewBtPrint) {
                    pendingPreviewBtPrint = false
                    sheet.dismiss()
                    printOpenPreviewToBluetooth()
                }
            }
        }

        btnScan.setOnClickListener {
            btnScan.isEnabled = false
            btnScan.text = "Scanning..."
            if (!printerManager.startDiscovery()) {
                btnScan.isEnabled = true
                btnScan.text = "Scan Nearby"
                Toast.makeText(this, "Could not start Bluetooth scan", Toast.LENGTH_SHORT).show()
            }
        }

        btnTest.setOnClickListener {
            val name = AppPrefs.getPrinterName(this) ?: "POS Printer"
            val cols = AppPrefs.getPaperCols(this)
            val bytes = EscPosFormatter.buildTestReceipt(name, cols)
            printerManager.printBytes(bytes) { _, msg ->
                Toast.makeText(this, msg, Toast.LENGTH_SHORT).show()
                refreshHeaderStatus()
                adapter.notifyDataSetChanged()
            }
        }

        btnDisconnect.setOnClickListener {
            printerManager.disconnect(clearSaved = true)
            refreshHeaderStatus()
            adapter.notifyDataSetChanged()
            Toast.makeText(this, "Printer disconnected & cleared", Toast.LENGTH_SHORT).show()
        }

        btnDone.setOnClickListener { sheet.dismiss() }

        sheet.show()
    }

    private fun showServerSettingsDialog(isFirstLaunch: Boolean = false) {
        val view = LayoutInflater.from(this).inflate(R.layout.dialog_server_settings, null)
        val etUrl = view.findViewById<TextInputEditText>(R.id.etServerUrl)
        val swDirectPos = view.findViewById<MaterialSwitch>(R.id.swDirectPosPrint)
        val swTicketAlerts = view.findViewById<MaterialSwitch>(R.id.swTicketAlerts)

        etUrl.setText(AppPrefs.getPortalUrl(this))
        swDirectPos.isChecked = AppPrefs.isDirectPosPrint(this)
        swTicketAlerts.isChecked = AppPrefs.isTicketNotificationsEnabled(this)

        MaterialAlertDialogBuilder(this)
            .setView(view)
            .setCancelable(!isFirstLaunch)
            .setPositiveButton("Save & Open") { _, _ ->
                val raw = etUrl.text?.toString() ?: ""
                AppPrefs.setPortalUrl(this, raw)
                AppPrefs.setDirectPosPrint(this, swDirectPos.isChecked)
                AppPrefs.setTicketNotificationsEnabled(this, swTicketAlerts.isChecked)
                if (swTicketAlerts.isChecked) {
                    requestNotificationPermissionIfNeeded()
                    TicketNotificationHelper.startMonitorService(this)
                    startForegroundTicketPolling()
                } else {
                    TicketNotificationHelper.stopMonitorService(this)
                    stopForegroundTicketPolling()
                }
                loadPortalUrl(AppPrefs.getPortalUrl(this))
            }
            .setNegativeButton(if (isFirstLaunch) "Use Default" else "Cancel") { _, _ ->
                if (isFirstLaunch) {
                    AppPrefs.setPortalUrl(this, getString(R.string.default_portal_url))
                    loadPortalUrl(AppPrefs.getPortalUrl(this))
                }
            }
            .show()
    }

    private fun printCurrentWebViewWithSystemManager() {
        val printManager = getSystemService(Context.PRINT_SERVICE) as? PrintManager ?: return
        val jobName = "Linko_ISP_Document_${System.currentTimeMillis()}"
        val adapter = webView.createPrintDocumentAdapter(jobName)
        printManager.print(jobName, adapter, PrintAttributes.Builder().build())
    }

    inner class LinkoJsBridge {
        @JavascriptInterface
        fun isPrinterConnected(): Boolean {
            return printerManager.isConnected() || !AppPrefs.getPrinterMac(this@MainActivity).isNullOrBlank()
        }

        @JavascriptInterface
        fun getPrinterName(): String {
            return printerManager.getConnectedName()
                ?: AppPrefs.getPrinterName(this@MainActivity)
                ?: ""
        }

        @JavascriptInterface
        fun openPrinterSettings() {
            runOnUiThread {
                ensureBluetoothPermissions { showBluetoothPrinterDialog() }
            }
        }

        @JavascriptInterface
        fun printPosUrl(url: String) {
            runOnUiThread { handlePosPrintRequest(url) }
        }

        @JavascriptInterface
        fun printPosJson(jsonStr: String) {
            runOnUiThread {
                ensureBluetoothPermissions {
                    try {
                        val json = JSONObject(jsonStr)
                        val bytes = EscPosFormatter.buildFromPosJson(json, AppPrefs.getPaperCols(this@MainActivity))
                        printerManager.printBytes(bytes) { _, msg ->
                            updatePrinterStatusPill()
                            Toast.makeText(this@MainActivity, msg, Toast.LENGTH_SHORT).show()
                        }
                    } catch (e: Throwable) {
                        Toast.makeText(this@MainActivity, "Invalid receipt data: ${e.message}", Toast.LENGTH_SHORT).show()
                    }
                }
            }
        }

        @JavascriptInterface
        fun printCurrentPreview() {
            runOnUiThread { printOpenPreviewToBluetooth() }
        }

        @JavascriptInterface
        fun triggerSystemPrint() {
            runOnUiThread { printCurrentWebViewWithSystemManager() }
        }
    }
}
