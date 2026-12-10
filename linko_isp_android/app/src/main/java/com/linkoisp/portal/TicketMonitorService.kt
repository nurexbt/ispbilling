package com.linkoisp.portal

import android.app.PendingIntent
import android.app.Service
import android.content.Intent
import android.content.pm.ServiceInfo
import android.os.Build
import android.os.IBinder
import androidx.core.app.NotificationCompat
import java.util.concurrent.Executors
import java.util.concurrent.ScheduledFuture
import java.util.concurrent.TimeUnit

class TicketMonitorService : Service() {

    private val scheduler = Executors.newSingleThreadScheduledExecutor()
    private var future: ScheduledFuture<*>? = null

    override fun onCreate() {
        super.onCreate()
        TicketNotificationHelper.ensureChannel(this)
    }

    override fun onStartCommand(intent: Intent?, flags: Int, startId: Int): Int {
        if (!AppPrefs.isTicketNotificationsEnabled(this) || !AppPrefs.isUrlConfigured(this)) {
            stopSelf()
            return START_NOT_STICKY
        }

        val openAppIntent = Intent(this, MainActivity::class.java).apply {
            this.flags = Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_SINGLE_TOP
        }
        val pi = PendingIntent.getActivity(
            this,
            7101,
            openAppIntent,
            PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE
        )

        val notif = NotificationCompat.Builder(this, TicketNotificationHelper.CHANNEL_MONITOR_ID)
            .setSmallIcon(R.drawable.ic_notification_ticket)
            .setContentTitle("Linko ISP Alert Monitor")
            .setContentText("Active for ticket SLA & ONU delivery alerts")
            .setPriority(NotificationCompat.PRIORITY_LOW)
            .setOngoing(true)
            .setSilent(true)
            .setContentIntent(pi)
            .build()

        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
            startForeground(
                MONITOR_NOTIFICATION_ID,
                notif,
                ServiceInfo.FOREGROUND_SERVICE_TYPE_DATA_SYNC
            )
        } else {
            startForeground(MONITOR_NOTIFICATION_ID, notif)
        }

        startPollingLoop()
        return START_STICKY
    }

    private fun startPollingLoop() {
        if (future != null && future?.isCancelled == false && future?.isDone == false) {
            return
        }
        future = scheduler.scheduleAtFixedRate({
            TicketNotificationHelper.pollAndNotify(applicationContext)
        }, 2, 25, TimeUnit.SECONDS)
    }

    override fun onBind(intent: Intent?): IBinder? = null

    override fun onDestroy() {
        future?.cancel(false)
        scheduler.shutdownNow()
        super.onDestroy()
    }

    companion object {
        private const val MONITOR_NOTIFICATION_ID = 7100
    }
}
