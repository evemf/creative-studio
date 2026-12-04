from datetime import datetime, timezone
from sqlalchemy import create_engine, String, Integer, DateTime, Boolean, ForeignKey, Text, Index
from sqlalchemy.orm import DeclarativeBase, Mapped, mapped_column, sessionmaker
from studio.config import DB_URL

connect_args = {'check_same_thread': False} if DB_URL.startswith('sqlite') else {}
engine=create_engine(DB_URL,connect_args=connect_args,pool_pre_ping=True)
SessionLocal=sessionmaker(bind=engine,expire_on_commit=False)

def now(): return datetime.now(timezone.utc)

class Base(DeclarativeBase): pass
class User(Base):
 __tablename__='users'
 id:Mapped[int]=mapped_column(primary_key=True)
 email:Mapped[str]=mapped_column(String(200),unique=True)
 password_hash:Mapped[str]=mapped_column(String(500))
 role:Mapped[str]=mapped_column(String(20),default='owner')
 created_at:Mapped[datetime]=mapped_column(DateTime(timezone=True),default=now)

class Brand(Base):
 __tablename__='brands'
 id:Mapped[int]=mapped_column(primary_key=True)
 name:Mapped[str]=mapped_column(String(120),nullable=False)
 slug:Mapped[str]=mapped_column(String(120),unique=True)
 tagline:Mapped[str]=mapped_column(String(280),default='')
 description:Mapped[str]=mapped_column(Text,default='')
 audience:Mapped[str]=mapped_column(String(500),default='')
 tone:Mapped[str]=mapped_column(String(400),default='')
 primary:Mapped[str]=mapped_column(String(7),default='#A8E3B0')
 secondary:Mapped[str]=mapped_column(String(7),default='#12151A')
 logo_asset_id:Mapped[int|None]=mapped_column(Integer,nullable=True)
 reels_week:Mapped[int]=mapped_column(Integer,default=3)
 stories_week:Mapped[int]=mapped_column(Integer,default=5)
 active:Mapped[bool]=mapped_column(Boolean,default=True)
 autopilot_enabled:Mapped[bool]=mapped_column(Boolean,default=False)
 created_at:Mapped[datetime]=mapped_column(DateTime(timezone=True),default=now)

class Asset(Base):
 __tablename__='assets'
 id:Mapped[int]=mapped_column(primary_key=True)
 brand_id:Mapped[int]=mapped_column(ForeignKey('brands.id'),index=True)
 filename:Mapped[str]=mapped_column(String(250))
 media_type:Mapped[str]=mapped_column(String(60))
 kind:Mapped[str]=mapped_column(String(30),default='photo')
 size:Mapped[int]=mapped_column(Integer)
 original_name:Mapped[str]=mapped_column(String(250),default='')
 created_at:Mapped[datetime]=mapped_column(DateTime(timezone=True),default=now)

class Campaign(Base):
 __tablename__='campaigns'
 id:Mapped[int]=mapped_column(primary_key=True)
 brand_id:Mapped[int]=mapped_column(ForeignKey('brands.id'),index=True)
 name:Mapped[str]=mapped_column(String(180))
 objective:Mapped[str]=mapped_column(String(40),default='awareness')
 brief:Mapped[str]=mapped_column(Text,default='')
 created_at:Mapped[datetime]=mapped_column(DateTime(timezone=True),default=now)

class Content(Base):
 __tablename__='content'
 id:Mapped[int]=mapped_column(primary_key=True)
 brand_id:Mapped[int]=mapped_column(ForeignKey('brands.id'),index=True)
 campaign_id:Mapped[int|None]=mapped_column(ForeignKey('campaigns.id'),nullable=True)
 title:Mapped[str]=mapped_column(String(180))
 kind:Mapped[str]=mapped_column(String(20),default='story')
 caption:Mapped[str]=mapped_column(Text,default='')
 headline:Mapped[str]=mapped_column(String(200),default='')
 subline:Mapped[str]=mapped_column(String(300),default='')
 cta:Mapped[str]=mapped_column(String(120),default='Descubre más')
 asset_id:Mapped[int|None]=mapped_column(ForeignKey('assets.id'),nullable=True)
 media_path:Mapped[str]=mapped_column(String(300),default='')
 status:Mapped[str]=mapped_column(String(25),default='draft')
 scheduled_at:Mapped[datetime|None]=mapped_column(DateTime(timezone=True),nullable=True)
 created_at:Mapped[datetime]=mapped_column(DateTime(timezone=True),default=now)

class WeeklyPlan(Base):
 __tablename__='weekly_plans'
 id:Mapped[int]=mapped_column(primary_key=True)
 brand_id:Mapped[int]=mapped_column(ForeignKey('brands.id'),index=True)
 year_week:Mapped[str]=mapped_column(String(12))
 status:Mapped[str]=mapped_column(String(20),default='running')
 detail:Mapped[str]=mapped_column(Text,default='')
 created_at:Mapped[datetime]=mapped_column(DateTime(timezone=True),default=now)
 __table_args__=(__import__('sqlalchemy').UniqueConstraint('brand_id','year_week'),)

class AgentRun(Base):
 __tablename__='agent_runs'
 id:Mapped[int]=mapped_column(primary_key=True)
 brand_id:Mapped[int]=mapped_column(ForeignKey('brands.id'),index=True)
 agent_name:Mapped[str]=mapped_column(String(60))
 action:Mapped[str]=mapped_column(String(100))
 status:Mapped[str]=mapped_column(String(30))
 detail:Mapped[str]=mapped_column(Text,default='')
 created_at:Mapped[datetime]=mapped_column(DateTime(timezone=True),default=now)

class Publication(Base):
 __tablename__='publications'
 __table_args__=(__import__('sqlalchemy').UniqueConstraint('content_id','platform'),)
 id:Mapped[int]=mapped_column(primary_key=True)
 content_id:Mapped[int]=mapped_column(ForeignKey('content.id'),index=True)
 platform:Mapped[str]=mapped_column(String(30))
 status:Mapped[str]=mapped_column(String(30),default='pending')
 external_id:Mapped[str]=mapped_column(String(250),default='')
 error:Mapped[str]=mapped_column(Text,default='')
 created_at:Mapped[datetime]=mapped_column(DateTime(timezone=True),default=now)

class SocialConnection(Base):
 __tablename__='social_connections'
 __table_args__=(__import__('sqlalchemy').UniqueConstraint('brand_id','platform'),)
 id:Mapped[int]=mapped_column(primary_key=True)
 brand_id:Mapped[int]=mapped_column(ForeignKey('brands.id'),index=True)
 platform:Mapped[str]=mapped_column(String(30))
 display_name:Mapped[str]=mapped_column(String(160),default='')
 status:Mapped[str]=mapped_column(String(30),default='not_connected')
 integration_id:Mapped[str]=mapped_column(String(200),default='')
 # NEVER store raw access tokens here. Implement encrypted token vault before enabling publication.
 created_at:Mapped[datetime]=mapped_column(DateTime(timezone=True),default=now)

Index('idx_content_status_schedule',Content.status,Content.scheduled_at)

def init_db(): Base.metadata.create_all(engine)

class BrandMember(Base):
 __tablename__='brand_members'
 user_id:Mapped[int]=mapped_column(ForeignKey('users.id'),primary_key=True)
 brand_id:Mapped[int]=mapped_column(ForeignKey('brands.id'),primary_key=True)

class Slide(Base):
 __tablename__='slides'
 id:Mapped[int]=mapped_column(primary_key=True)
 content_id:Mapped[int]=mapped_column(ForeignKey('content.id'),index=True)
 position:Mapped[int]=mapped_column(Integer)
 headline:Mapped[str]=mapped_column(String(200),default='')
 body:Mapped[str]=mapped_column(String(300),default='')
 asset_id:Mapped[int|None]=mapped_column(ForeignKey('assets.id'),nullable=True)
 media_path:Mapped[str]=mapped_column(String(300),default='')
 __table_args__=(__import__('sqlalchemy').UniqueConstraint('content_id','position'),)

class InstagramJob(Base):
 __tablename__='instagram_jobs'
 id:Mapped[int]=mapped_column(primary_key=True)
 content_id:Mapped[int]=mapped_column(ForeignKey('content.id'),unique=True)
 due:Mapped[datetime]=mapped_column(DateTime(timezone=True),index=True)
 state:Mapped[str]=mapped_column(String(30),default='queued')
 external_id:Mapped[str]=mapped_column(String(250),default='')

class BrandPolicy(Base):
 __tablename__='brand_policies'
 brand_id:Mapped[int]=mapped_column(ForeignKey('brands.id'),primary_key=True)
 auto_publish:Mapped[bool]=mapped_column(Boolean,default=False)
 budget_cents:Mapped[int]=mapped_column(Integer,default=0)

class SecretCredential(Base):
 __tablename__='secret_credentials'
 brand_id:Mapped[int]=mapped_column(ForeignKey('brands.id'),primary_key=True)
 encrypted:Mapped[str]=mapped_column(Text)

class InsightSnapshot(Base):
 __tablename__='insight_snapshots'
 publication_id:Mapped[int]=mapped_column(ForeignKey('publications.id'),primary_key=True)
 payload:Mapped[str]=mapped_column(Text)
 updated_at:Mapped[datetime]=mapped_column(DateTime(timezone=True),default=now)

class Spend(Base):
 __tablename__='spend'
 id:Mapped[int]=mapped_column(primary_key=True)
 brand_id:Mapped[int]=mapped_column(ForeignKey('brands.id'),index=True)
 month:Mapped[str]=mapped_column(String(7))
 cents:Mapped[int]=mapped_column(Integer)
 state:Mapped[str]=mapped_column(String(20),default='reserved')

class AccountState(Base):
 __tablename__='account_states'
 user_id:Mapped[int]=mapped_column(ForeignKey('users.id'),primary_key=True)
 suspended:Mapped[bool]=mapped_column(Boolean,default=False)
 version:Mapped[int]=mapped_column(Integer,default=0)

class LoginThrottle(Base):
 __tablename__='login_throttles'
 key:Mapped[str]=mapped_column(String(64),primary_key=True)
 failures:Mapped[int]=mapped_column(Integer,default=0)
 until:Mapped[int]=mapped_column(Integer,default=0)

class AccessAudit(Base):
 __tablename__='access_audit'
 id:Mapped[int]=mapped_column(primary_key=True)
 user_id:Mapped[int]=mapped_column(Integer,index=True)
 actor_id:Mapped[int]=mapped_column(Integer)
 action:Mapped[str]=mapped_column(String(40))
 created_at:Mapped[datetime]=mapped_column(DateTime(timezone=True),default=now)

class SlideDesign(Base):
 __tablename__='slide_designs'
 slide_id:Mapped[int]=mapped_column(ForeignKey('slides.id'),primary_key=True)
 document:Mapped[str]=mapped_column(Text)

class DesignRevision(Base):
 __tablename__='design_revisions'
 id:Mapped[int]=mapped_column(primary_key=True)
 slide_id:Mapped[int]=mapped_column(ForeignKey('slides.id'),index=True)
 document:Mapped[str]=mapped_column(Text,default='')
 media_path:Mapped[str]=mapped_column(String(300),default='')
 created_at:Mapped[datetime]=mapped_column(DateTime(timezone=True),default=now)
