package com.linkoisp.portal

import android.Manifest
import android.app.AlarmManager
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.app.job.JobInfo
import android.app.job.JobScheduler
import android.content.ComponentName
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.os.Build
import android.os.SystemClock
import android.webkit.CookieManager
import androidx.core.app.NotificationCompat
import androidx.core.app.NotificationManagerCompat
import androidx.core.content.ContextCompat
import org.json.JSONObject
import java.net.HttpURLConnection
import java.net.URL

object TicketNotificationHelper {
    const val CHANNEL_ID = "linko_ticket_alerts"
    const val EXTRA_OPEN_TICKETS = "extra_open_tickets"
    private const val JOB_ID = 7102

    fun hasNotificationPermission(context: Context): Boolean {
        return if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
            ContextCompat.checkSelfPermission(context, Manifest.permission.POST_NOTIFICATIONS) ==
                PackageManager.PERMISSION_GRANTED
        } else {
            true
        }
    }

    fun ensureChannel(context: Context) {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
            val mgr = context.getSystemService(Context.NOTIFICATION_SERVICE) as? NotificationManager ?: return
            if (mgr.getNotificationChannel(CHANNEL_ID) == null) {
                val ch = NotificationChannel(
                    CHANNEL_ID,
                    "Ticket Alerts & SLA",
                    NotificationManager.IMPORTANCE_HIGH
                ).apply {
                    description = "Alerts when tickets are assigned, 10m before threshold, and on overtime"
                    enableVibration(true)
                    enableLights(true)
                }
                mgr.createNotificationChannel(ch)
            }
        }
    }

    fun scheduleBackgroundPolling(context: Context) {
        val scheduler = context.getSystemService(Context.JOB_SCHEDULER_SERVICE) as? JobScheduler ?: return
        val existing = scheduler.allPendingJobs.any { it.id == JOB_ID }
        if (existing) return

        val component = ComponentName(context, TicketPollJobService::class.java)
        val info = JobInfo.Builder(JOB_ID, component)
            .setRequiredNetworkType(JobInfo.NETWORK_TYPE_ANY)
            .setPeriodic(15 * 60 * 1000L)
            .setPersisted(true)
            .build()
        try {
            scheduler.schedule(info)
        } catch (_: Throwable) {
        }
    }

    @Synchronized
    fun pollAndNotify(context: Context, userAgent: String = "LinkoISP-Android") {
        if (!AppPrefs.isTicketNotificationsEnabled(context)) return
        if (!AppPrefs.isUrlConfigured(context)) return

        val baseUrl = AppPrefs.getPortalUrl(context)
        val apiUrl = "$baseUrl/ajax/get_ticket_notifications.php"

        try {
            val body = fetchUrlWithCookies(apiUrl, userAgent) ?: return
            val trimmed = body.trimStart()
            if (!trimmed.startsWith("{")) return

            val json = JSONObject(trimmed)
            if (json.optString("status") != "success") return

            val ticketsPath = json.optString("tickets_path", "")
            if (ticketsPath.isNotBlank()) {
                AppPrefs.saveTicketsPath(context, ticketsPath)
            }

            ensureChannel(context)
            val notifiedKeys = AppPrefs.getNotifiedKeys(context)
            val alreadySeeded = AppPrefs.isNotifSeeded(context)

            val events = json.optJSONArray("events")
            var keysChanged = false

            if (events != null) {
                for (i in 0 until events.length()) {
                    val ev = events.optJSONObject(i) ?: continue
                    val key = ev.optString("key", "")
                    if (key.isBlank() || notifiedKeys.contains(key)) continue

                    val ageSec = ev.optInt("age_sec", 0)
                    // On initial install seed, skip flooding alerts older than 1 hour
                    if (!alreadySeeded && ageSec > 3600) {
                        notifiedKeys.add(key)
                        keysChanged = true
                        continue
                    }

                    val title = ev.optString("title", "Support Ticket Update")
                    val msg = ev.optString("body", "")
                    val type = ev.optString("type", "assigned")

                    if (hasNotificationPermission(context)) {
                        showSystemNotification(context, key, type, title, msg)
                    }
                    notifiedKeys.add(key)
                    keysChanged = true
                }
            }

            if (!alreadySeeded) {
                AppPrefs.setNotifSeeded(context, true)
            }
            if (keysChanged) {
                AppPrefs.saveNotifiedKeys(context, notifiedKeys)
            }

            // Schedule wakeup alarms for upcoming 10-min warnings & thresholds
            val alarms = json.optJSONArray("upcoming_alarms")
            if (alarms != null && alarms.length() > 0) {
                val uniqueDelays = mutableListOf<Int>()
                for (i in 0 until alarms.length()) {
                    val item = alarms.optJSONObject(i) ?: continue
                    val delay = item.optInt("delay_sec", -1)
                    if (delay > 5 && delay <= 48 * 3600) {
                        uniqueDelays.add(delay)
                    }
                }
                scheduleUpcomingWakeups(context, uniqueDelays)
            }
        } catch (_: Throwable) {
            // Silent ignore on transient network offline in background
        }
    }

    private fun scheduleUpcomingWakeups(context: Context, rawDelaysSec: List<Int>) {
        if (rawDelaysSec.isEmpty()) return
        val alarmManager = context.getSystemService(Context.ALARM_SERVICE) as? AlarmManager ?: return

        // Sort and cluster nearby triggers within 20 seconds, capping to next 4 wakeups
        val sorted = rawDelaysSec.sorted()
        val chosen = mutableListOf<Int>()
        for (d in sorted) {
            if (chosen.isEmpty() || d - chosen.last() >= 20) {
                chosen.add(d)
                if (chosen.size >= 4) break
            }
        }

        chosen.forEachIndexed { idx, delaySec ->
            val intent = Intent(context, TicketAlarmReceiver::class.java)
            val flags = PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE
            val pi = PendingIntent.getBroadcast(context, 9200 + idx, intent, flags)
            val triggerAt = SystemClock.elapsedRealtime() + (delaySec * 1000L) + 1500L
            try {
                alarmManager.setAndAllowWhileIdle(AlarmManager.ELAPSED_REALTIME_WAKEUP, triggerAt, pi)
            } catch (_: Throwable) {
                try {
                    alarmManager.set(AlarmManager.ELAPSED_REALTIME_WAKEUP, triggerAt, pi)
                } catch (_: Throwable) {
                }
            }
        }
    }

    private fun showSystemNotification(
        context: Context,
        key: String,
        type: String,
        title: String,
        body: String
    ) {
        val openIntent = Intent(context, MainActivity::class.java).apply {
            flags = Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_SINGLE_TOP or Intent.FLAG_ACTIVITY_CLEAR_TOP
            putExtra(EXTRA_OPEN_TICKETS, true)
        }
        val piFlags = PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE
        val pendingIntent = PendingIntent.getActivity(context, key.hashCode(), openIntent, piFlags)

        val accentColor = when (type) {
            "threshold_reached" -> ContextCompat.getColor(context, R.color.danger)
            "warning_10m" -> ContextCompat.getColor(context, R.color.warning)
            else -> ContextCompat.getColor(context, R.color.primary)
        }

        val builder = NotificationCompat.Builder(context, CHANNEL_ID)
            .setSmallIcon(R.drawable.ic_notification_ticket)
            .setColor(accentColor)
            .setContentTitle(title)
            .setContentText(body)
            .setStyle(NotificationCompat.BigTextStyle().bigText(body))
            .setPriority(NotificationCompat.PRIORITY_HIGH)
            .setDefaults(NotificationCompat.DEFAULT_ALL)
            .setAutoCancel(true)
            .setContentIntent(pendingIntent)

        try {
            NotificationManagerCompat.from(context).notify(key.hashCode(), builder.build())
        } catch (_: SecurityException) {
        }
    }

    private fun fetchUrlWithCookies(startUrl: String, userAgent: String): String? {
        var currentUrl = startUrl
        repeat(4) {
            val cookies = try {
                CookieManager.getInstance().getCookie(currentUrl) ?: ""
            } catch (_: Throwable) {
                ""
            }
            val conn = (URL(currentUrl).openConnection() as HttpURLConnection).apply {
                instanceFollowRedirects = false
                requestMethod = "GET"
                connectTimeout = 8000
                readTimeout = 8000
                if (userAgent.isNotBlank()) setRequestProperty("User-Agent", userAgent)
                if (cookies.isNotEmpty()) setRequestProperty("Cookie", cookies)
            }
            val code = conn.responseCode
            if (code in listOf(301, 302, 303, 307, 308)) {
                val location = conn.getHeaderField("Location")
                conn.disconnect()
                if (location.isNullOrBlank()) return null
                currentUrl = URL(URL(currentUrl), location).toString()
                return@repeat
            }
            if (code !in 200..299) {
                conn.disconnect()
                return null
            }
            val text = conn.inputStream.bufferedReader(Charsets.UTF_8).use { it.readText() }
            conn.disconnect()
            return text
        }
        return null
    }
}
