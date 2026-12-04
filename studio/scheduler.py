"""Dedicated single-instance weekly planner. Run as the `scheduler` Compose service."""
import logging
import time
from studio.db import init_db
from studio.autopilot import run_all
from studio.instagram_jobs import run_due

logging.basicConfig(level=logging.INFO,format='%(asctime)s %(levelname)s %(message)s')

def main():
    init_db()
    last=0
    while True:
        try:
            run_due()
            if time.monotonic()-last>=3600 or not last:
                last=time.monotonic()
                result=run_all()
                logging.info('Planificación semanal: %s',result)
        except Exception:
            logging.exception('Fallo en planificación semanal')
        time.sleep(30)

if __name__=='__main__':main()
