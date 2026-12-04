from dataclasses import dataclass
from sqlalchemy.orm import Session
from studio.db import AgentRun

@dataclass
class AgentContext:
 db:Session
 brand_id:int

def record(ctx:AgentContext,agent_name:str,action:str,status:str='completed',detail:str=''):
 ctx.db.add(AgentRun(brand_id=ctx.brand_id,agent_name=agent_name,action=action,status=status,detail=detail[:2000]))
 ctx.db.commit()
