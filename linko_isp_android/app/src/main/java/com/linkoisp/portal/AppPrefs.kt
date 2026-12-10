package com.linkoisp.portal

import android.content.Context
import android.content.SharedPreferences

object AppPrefs {
    private const val PREF_NAME = "linko_isp_prefs"
    private const val KEY_PORTAL_URL = "portal_url"
    private const val KEY_PRINTER_MAC = "printer_mac"
    private const val KEY_PRINTER_NAME = "printer_name"
    private const val KEY_PAPER_COLS = "paper_cols"
    private const val KEY_DIRECT_POS = "direct_pos_print"
    private const val KEY_URL_CONFIGURED = "url_configured"
    private const val KEY_TICKET_NOTIFS = "ticket_notifications"
    private const val KEY_NOTIF_SEEDED = "ticket_notif_seeded"
    private const val KEY_NOTIFIED_KEYS = "ticket_notified_keys_ordered"
    private const val KEY_TICKETS_PATH = "ticket_portal_path"
    private const val KEY_MONITOR_TOKEN = "app_monitor_token"

    private fun prefs(context: Context): SharedPreferences {
        return context.getSharedPreferences(PREF_NAME, Context.MODE_PRIVATE)
    }

    fun getPortalUrl(context: Context): String {
        val raw = prefs(context).getString(KEY_PORTAL_URL, null)
            ?: context.getString(R.string.default_portal_url)
        return normalizeUrl(raw)
    }

    fun setPortalUrl(context: Context, url: String) {
        prefs(context).edit()
            .putString(KEY_PORTAL_URL, normalizeUrl(url))
            .putBoolean(KEY_URL_CONFIGURED, true)
            .apply()
    }

    fun isUrlConfigured(context: Context): Boolean {
        return prefs(context).getBoolean(KEY_URL_CONFIGURED, false)
    }

    fun normalizeUrl(input: String): String {
        var u = input.trim()
        if (u.isEmpty()) return "http://192.168.0.100/billsoft"
        if (!u.startsWith("http://", ignoreCase = true) && !u.startsWith("https://", ignoreCase = true)) {
            u = "https://$u"
        }
        return u.trimEnd('/')
    }

    fun savePrinter(context: Context, mac: String, name: String) {
        prefs(context).edit()
            .putString(KEY_PRINTER_MAC, mac)
            .putString(KEY_PRINTER_NAME, name)
            .apply()
    }

    fun clearPrinter(context: Context) {
        prefs(context).edit()
            .remove(KEY_PRINTER_MAC)
            .remove(KEY_PRINTER_NAME)
            .apply()
    }

    fun getPrinterMac(context: Context): String? = prefs(context).getString(KEY_PRINTER_MAC, null)

    fun getPrinterName(context: Context): String? = prefs(context).getString(KEY_PRINTER_NAME, null)

    fun getPaperCols(context: Context): Int = prefs(context).getInt(KEY_PAPER_COLS, 32)

    fun setPaperCols(context: Context, cols: Int) {
        prefs(context).edit().putInt(KEY_PAPER_COLS, if (cols == 48) 48 else 32).apply()
    }

    fun isDirectPosPrint(context: Context): Boolean = prefs(context).getBoolean(KEY_DIRECT_POS, true)

    fun setDirectPosPrint(context: Context, enabled: Boolean) {
        prefs(context).edit().putBoolean(KEY_DIRECT_POS, enabled).apply()
    }

    fun isTicketNotificationsEnabled(context: Context): Boolean = prefs(context).getBoolean(KEY_TICKET_NOTIFS, true)

    fun setTicketNotificationsEnabled(context: Context, enabled: Boolean) {
        prefs(context).edit().putBoolean(KEY_TICKET_NOTIFS, enabled).apply()
    }

    fun isNotifSeeded(context: Context): Boolean = prefs(context).getBoolean(KEY_NOTIF_SEEDED, false)

    fun setNotifSeeded(context: Context, seeded: Boolean) {
        prefs(context).edit().putBoolean(KEY_NOTIF_SEEDED, seeded).apply()
    }

    fun getNotifiedKeys(context: Context): LinkedHashSet<String> {
        val raw = prefs(context).getString(KEY_NOTIFIED_KEYS, "") ?: ""
        val set = LinkedHashSet<String>()
        if (raw.isNotEmpty()) {
            raw.split("\n").filter { it.isNotBlank() }.forEach { set.add(it) }
        }
        return set
    }

    fun saveNotifiedKeys(context: Context, keys: LinkedHashSet<String>) {
        // Cap stored keys to most recent 250 entries
        val trimmed = if (keys.size > 250) {
            keys.toList().takeLast(250)
        } else {
            keys.toList()
        }
        prefs(context).edit().putString(KEY_NOTIFIED_KEYS, trimmed.joinToString("\n")).apply()
    }

    fun getTicketsPath(context: Context): String =
        prefs(context).getString(KEY_TICKETS_PATH, "support_tickets.php") ?: "support_tickets.php"

    fun saveTicketsPath(context: Context, path: String) {
        val clean = path.trim().trimStart('/')
        if (clean.isNotEmpty()) {
            prefs(context).edit().putString(KEY_TICKETS_PATH, clean).apply()
        }
    }

    fun getMonitorToken(context: Context): String? = prefs(context).getString(KEY_MONITOR_TOKEN, null)

    fun saveMonitorToken(context: Context, token: String) {
        val clean = token.trim()
        if (clean.isNotEmpty()) {
            prefs(context).edit().putString(KEY_MONITOR_TOKEN, clean).apply()
        }
    }

    fun clearMonitorToken(context: Context) {
        prefs(context).edit().remove(KEY_MONITOR_TOKEN).apply()
    }
}
