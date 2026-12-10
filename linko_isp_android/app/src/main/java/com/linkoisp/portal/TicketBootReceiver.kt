package com.linkoisp.portal

import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent

class TicketBootReceiver : BroadcastReceiver() {
    override fun onReceive(context: Context, intent: Intent?) {
        val action = intent?.action ?: return
        if (action == Intent.ACTION_BOOT_COMPLETED ||
            action == "android.intent.action.QUICKBOOT_POWERON" ||
            action == Intent.ACTION_MY_PACKAGE_REPLACED
        ) {
            if (AppPrefs.isTicketNotificationsEnabled(context) && AppPrefs.isUrlConfigured(context)) {
                TicketNotificationHelper.scheduleBackgroundPolling(context)
                TicketNotificationHelper.startMonitorService(context)
            }
        }
    }
}
