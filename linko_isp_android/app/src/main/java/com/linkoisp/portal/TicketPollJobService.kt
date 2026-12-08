package com.linkoisp.portal

import android.app.job.JobParameters
import android.app.job.JobService
import java.util.concurrent.Executors

class TicketPollJobService : JobService() {
    private val executor = Executors.newSingleThreadExecutor()

    override fun onStartJob(params: JobParameters?): Boolean {
        val appCtx = applicationContext
        executor.execute {
            try {
                TicketNotificationHelper.pollAndNotify(appCtx)
            } finally {
                jobFinished(params, false)
            }
        }
        return true
    }

    override fun onStopJob(params: JobParameters?): Boolean {
        return true
    }
}
